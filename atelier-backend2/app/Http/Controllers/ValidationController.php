<?php

namespace App\Http\Controllers;

use App\Models\FeuilleNote;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Workflow : Brouillon → Soumis → Validé → Verrouillé (ou Rejeté)
class ValidationController extends Controller
{
    public function index(Request $request)
    {
        $statut = $request->get('statut', 'soumis');
        $role = auth()->user()->role;
        $dansPerimetre = fn ($query) => $query
            ->when(
                $role === 'chef_filiere',
                fn ($query) => $query->whereHas('module.filiere', fn ($query) => $query->where('responsable_id', auth()->id()))
            )
            ->when(
                $role === 'enseignant',
                fn ($query) => $query->whereHas('module', fn ($query) => $query->where('responsable_id', auth()->id()))
            );

        $notes = $dansPerimetre(Note::with('etudiant', 'module.semestre.niveau'))
            ->when($statut !== 'tous', fn ($q) => $q->where('statut', $statut))
            ->when($request->module_id, fn ($q, $m) => $q->where('module_id', $m))
            ->when($request->filiere_id, fn ($q, $f) => $q->whereHas('module', fn ($q) => $q->where('filiere_id', $f)))
            ->when($request->recherche, fn ($q, $r) => $q->whereHas('etudiant', fn ($q) => $q->where('nom', 'like', "%$r%")->orWhere('prenom', 'like', "%$r%")->orWhere('matricule', 'like', "%$r%")))
            ->orderBy('module_id')->paginate(25)->withQueryString();

        $compteurs = [
            'soumis' => $dansPerimetre(Note::where('statut', 'soumis'))->count(),
            'valide' => $dansPerimetre(Note::where('statut', 'valide'))->whereDate('updated_at', today())->count(),
            'rejete' => $dansPerimetre(Note::where('statut', 'rejete'))->count(),
            'total' => $dansPerimetre(Note::query())->count(),
        ];

        $historiqueNotes = DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->where('cible_type', 'Note')
            ->whereIn('cible_id', $notes->pluck('id'))
            ->select('journal_audit.*', 'users.prenom', 'users.nom')
            ->orderByDesc('journal_audit.id')
            ->get()
            ->groupBy('cible_id');

        $feuilleIds = $notes->pluck('feuille_note_id')->filter()->unique()->values();
        $validationsFeuilles = DB::table('validations')
            ->leftJoin('users', 'users.id', '=', 'validations.user_id')
            ->whereIn('feuille_note_id', $feuilleIds)
            ->select('validations.*', 'users.prenom', 'users.nom')
            ->orderByDesc('validations.id')
            ->get()
            ->groupBy('feuille_note_id');

        return view('validation.index', [
            'notes' => $notes,
            'statut' => $statut,
            'compteurs' => $compteurs,
            'historiqueNotes' => $historiqueNotes,
            'validationsFeuilles' => $validationsFeuilles,
            'filieres' => Filiere::when($role === 'chef_filiere', fn ($query) => $query->where('responsable_id', auth()->id()))
                ->orderBy('nom')->get(),
            'modules' => Module::when($role === 'chef_filiere', fn ($query) => $query->whereHas('filiere', fn ($query) => $query->where('responsable_id', auth()->id())))
                ->when($role === 'enseignant', fn ($query) => $query->where('responsable_id', auth()->id()))
                ->orderBy('code')->get(),
        ]);
    }

    public function rectifier(Request $request, Note $note)
    {
        abort_unless(auth()->user()->role !== 'administrateur', 403, 'Le compte administrateur technique ne peut pas modifier de notes.');
        abort_unless($this->noteDansPerimetre($note), 403);

        if ($note->statut === 'verrouille') {
            return back()->with('erreur', 'Cette note est verrouillée et ne peut plus être modifiée.');
        }

        $donnees = $request->validate([
            'note_devoir' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'note_tp' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'note_cc' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'note_examen' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
        ]);

        $notesApres = [
            'note_devoir' => $donnees['note_devoir'] ?? $note->note_devoir,
            'note_tp' => $donnees['note_tp'] ?? $note->note_tp,
            'note_cc' => $donnees['note_cc'] ?? $note->note_cc,
            'note_examen' => $donnees['note_examen'] ?? $note->note_examen,
        ];
        $moyenneApres = Note::calculerMoyenne(
            $notesApres['note_devoir'],
            $notesApres['note_tp'],
            $notesApres['note_cc'],
            $notesApres['note_examen']
        );
        $avant = $note->only(['note_devoir', 'note_tp', 'note_cc', 'note_examen', 'moyenne', 'statut']);
        $statutApres = $note->session === 'normale'
            && ($moyenneApres === null || $moyenneApres < 10)
            && $note->statut === 'valide'
                ? 'soumis'
                : $note->statut;

        $note->update($notesApres + [
            'statut' => $statutApres,
            'corrige_manuellement' => true,
        ]);
        Audit::log('rectification_validation', $note, $avant, $note->only(['note_devoir', 'note_tp', 'note_cc', 'note_examen', 'moyenne', 'statut']));

        return back()->with('success', "La note de {$note->etudiant?->nom_complet} a été rectifiée.");
    }

    public function traiter(Request $request)
    {
        abort_unless(auth()->user()->role !== 'administrateur', 403, 'Le compte administrateur technique ne peut pas modifier de notes.');

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:notes,id',
            'action' => 'required|in:valider,rejeter,verrouiller',
            'motif' => 'required_if:action,rejeter|nullable|string|max:255',
        ], ['ids.required' => 'Sélectionnez au moins une note.', 'motif.required_if' => 'Indiquez le motif du rejet.']);

        $selection = Note::with('module.filiere')->whereIn('id', $request->ids)->get();

        if ($selection->contains(fn (Note $note) => ! $this->noteDansPerimetre($note))) {
            abort(403);
        }

        if ($request->action === 'valider' && $selection->contains(
            fn (Note $note) => $note->session === 'normale'
                && ($note->moyenne === null || (float) $note->moyenne < 10)
        )) {
            throw ValidationException::withMessages([
                'ids' => 'Une note normale inférieure à 10/20 doit être reprise en session de rattrapage et ne peut pas être validée.',
            ]);
        }

        if (in_array($request->action, ['valider', 'verrouiller'], true)
            && $selection->contains(fn (Note $note) => (int) $note->saisi_par === (int) auth()->id())) {
            abort(403, 'Vous ne pouvez pas valider une note que vous avez saisie.');
        }

        // Transitions autorisées
        $transitions = [
            'valider' => [['soumis'], 'valide'],
            'rejeter' => [['soumis', 'valide'], 'rejete'],
            'verrouiller' => [['valide'], 'verrouille'],
        ];
        [$depuis, $vers] = $transitions[$request->action];

        $etape = match (auth()->user()->role) {
            'enseignant' => 'enseignant',
            'chef_filiere' => 'chef_filiere',
            default => 'responsable_pedagogique',
        };

        $nb = 0;
        DB::transaction(function () use ($request, $depuis, $vers, $etape, &$nb) {
            $feuillesImpactees = [];
            foreach (Note::whereIn('id', $request->ids)->whereIn('statut', $depuis)->lockForUpdate()->get() as $note) {
                $avant = $note->statut;
                $note->update([
                    'statut' => $vers,
                    'motif_rejet' => $vers === 'rejete' ? $request->motif : null,
                ]);
                Audit::log('validation_'.$request->action, $note, ['statut' => $avant], ['statut' => $vers], $request->motif);
                if ($note->feuille_note_id) {
                    $feuillesImpactees[] = (int) $note->feuille_note_id;
                    if (in_array($request->action, ['valider', 'rejeter'], true)) {
                        $validateur = auth()->user();
                        DB::table('validations')->insert([
                            'feuille_note_id' => $note->feuille_note_id,
                            'user_id' => $validateur->id,
                            'etape' => $etape,
                            'decision' => $request->action === 'valider' ? 'valide' : 'rejete',
                            'commentaire' => $request->motif,
                            'signature_verifiee' => ! empty($validateur->signature_hash),
                            'signature_empreinte' => $validateur->signature_hash,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
                $nb++;
            }

            foreach (array_unique($feuillesImpactees) as $feuilleId) {
                FeuilleNote::synchroniserStatut($feuilleId);
            }
        });

        $ignorees = count($request->ids) - $nb;

        return back()->with('success', "$nb note(s) traitée(s).".($ignorees ? " $ignorees ignorée(s) (statut incompatible)." : ''));
    }

    private function noteDansPerimetre(Note $note): bool
    {
        return match (auth()->user()->role) {
            'chef_filiere' => (int) $note->module?->filiere?->responsable_id === (int) auth()->id(),
            'enseignant' => (int) $note->module?->responsable_id === (int) auth()->id(),
            default => true,
        };
    }
}
