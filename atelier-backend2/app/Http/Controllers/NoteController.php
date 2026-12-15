<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Module;
use App\Models\Note;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Saisie des notes d'un module (à partir de la feuille scannée)
class NoteController extends Controller
{
    public function index(Request $request)
    {
        $role = auth()->user()->role;
        $modules = Module::with('semestre.niveau')
            ->where('statut', 'actif')->where('cloture', false)
            ->when($role === 'enseignant', fn ($q) => $q->where('responsable_id', auth()->id()))
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('filiere', fn ($filiere) => $filiere->where('responsable_id', auth()->id())))
            ->orderBy('code')->get();

        $moduleId = $request->integer('module_id');
        $module = $moduleId
            ? $modules->first(fn (Module $candidate) => (int) $candidate->id === $moduleId)
            : null;

        if ($moduleId && ! $module) {
            abort(404);
        }

        $session = in_array($request->get('session'), ['normale', 'rattrapage'], true)
            ? $request->get('session')
            : 'normale';
        $annee = AnneeAcademique::courante();
        $lignes = collect();
        $etudiants = collect();
        $etudiant = null;
        $modulesEtudiant = collect();
        $notesParModule = collect();
        $feuilles = collect();
        $feuilleActive = null;
        $modeParEtudiant = $role === 'enseignant' && ! $moduleId;

        if ($modeParEtudiant) {
            abort_unless($annee, 409, 'Aucune année académique n’est configurée.');

            $moduleIds = $modules->modelKeys();
            if ($request->filled('etudiant_id')) {
                $etudiant = Etudiant::where('annee_academique_id', $annee->id)
                    ->with(['modules' => fn ($query) => $query
                        ->wherePivot('annee_academique_id', $annee->id)
                        ->with('semestre.niveau', 'responsable')
                        ->orderBy('modules.code')])
                    ->findOrFail($request->integer('etudiant_id'));

                abort_unless($etudiant->modules->contains(fn (Module $module) => $modules->contains('id', $module->id)), 404);
                $modulesEtudiant = $etudiant->modules;
                $notesParModule = Note::where('etudiant_id', $etudiant->id)
                    ->where('annee_academique_id', $annee->id)
                    ->where('session', $session)
                    ->whereIn('module_id', $moduleIds)->get()->keyBy('module_id');
            } elseif ($moduleIds !== []) {
                $etudiants = Etudiant::query()
                    ->where('annee_academique_id', $annee->id)
                    ->whereHas('modules', fn ($query) => $query
                        ->whereIn('modules.id', $moduleIds)
                        ->where('etudiant_module.annee_academique_id', $annee->id))
                    ->with(['modules' => fn ($query) => $query
                        ->whereIn('modules.id', $moduleIds)
                        ->wherePivot('annee_academique_id', $annee->id)
                        ->orderBy('modules.code')])
                    ->orderBy('nom')->orderBy('prenom')->get();
            }
        }

        if ($module) {
            abort_unless($annee, 409, 'Aucune année académique n’est configurée.');

            $notes = Note::where('module_id', $module->id)->where('annee_academique_id', $annee->id)
                ->where('session', $session)->get()->keyBy('etudiant_id');
            $feuilles = FeuilleNote::where('module_id', $module->id)
                ->where('annee_academique_id', $annee->id)->latest()->get();

            $feuilleId = $request->integer('feuille');
            $feuilleActive = $feuilleId ? $feuilles->firstWhere('id', $feuilleId) : $feuilles->first();
            $ocrParEtudiant = collect($feuilleActive?->donnees_ocr['lignes'] ?? [])
                ->filter(fn ($l) => ! empty($l['etudiant_id']))
                ->keyBy('etudiant_id');

            $lignes = $module->etudiants((int) $annee->id)
                ->where('etudiants.annee_academique_id', $annee->id)
                ->get()->map(fn ($e) => [
                    'etudiant' => $e,
                    'note' => $notes->get($e->id),
                    'ocr' => $ocrParEtudiant->get($e->id),
                ]);
        }

        return view('notes.index', compact(
            'modules',
            'module',
            'session',
            'lignes',
            'modeParEtudiant',
            'etudiants',
            'etudiant',
            'modulesEtudiant',
            'notesParModule',
            'feuilles',
            'feuilleActive'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'module_id' => 'required|exists:modules,id',
            'session' => 'required|in:normale,rattrapage',
            'delete_note_id' => 'nullable|integer|exists:notes,id',
            'return_to_etudiant_id' => 'nullable|integer|exists:etudiants,id',
        ]);

        $module = Module::with('semestre')->whereKey($request->module_id)
            ->where('statut', 'actif')->where('cloture', false)->firstOrFail();

        if (auth()->user()->role === 'enseignant' && (int) $module->responsable_id !== (int) auth()->id()) {
            abort(403);
        }

        $annee = AnneeAcademique::courante();

        if (! $annee) {
            throw ValidationException::withMessages(['annee_academique_id' => 'Aucune année académique n’est configurée.']);
        }

        if ($request->filled('delete_note_id')) {
            $note = Note::whereKey($request->integer('delete_note_id'))
                ->where('module_id', $module->id)
                ->where('annee_academique_id', $annee->id)
                ->where('session', $request->session)
                ->firstOrFail();

            if (! $note->modifiable()) {
                return back()->with('erreur', 'Seules les notes en brouillon ou rejetées peuvent être supprimées.');
            }

            DB::transaction(function () use ($note) {
                $feuilleId = $note->feuille_note_id;
                Audit::log('suppression_note', $note, $note->toArray());
                $note->delete();

                if ($feuilleId) {
                    FeuilleNote::synchroniserStatut((int) $feuilleId);
                }
            });

            $destination = $request->filled('return_to_etudiant_id')
                ? route('notes.index', ['etudiant_id' => $request->return_to_etudiant_id, 'session' => $request->session])
                : route('notes.index', ['module_id' => $module->id, 'session' => $request->session]);

            return redirect($destination)
                ->with('success', "La note de {$note->etudiant?->nom_complet} a été supprimée.");
        }

        $request->validate([
            'action' => 'required|in:brouillon,soumettre',
            'notes' => 'sometimes|array',
            'notes.*' => 'array',
            'notes.*.devoir' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'notes.*.tp' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'notes.*.cc' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'notes.*.examen' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'feuille_note_id' => 'nullable|exists:feuilles_notes,id',
        ], [
            'notes.*.*.max' => 'Une note ne peut pas dépasser 20.',
            'notes.*.*.min' => 'Une note ne peut pas être négative.',
            'notes.*.*.numeric' => 'Les notes doivent être des nombres.',
            'notes.*.*.decimal' => 'Une note ne peut pas avoir plus de deux décimales.',
        ]);

        $notesSaisies = $request->input('notes', []);
        $identifiantsEtudiants = array_values(array_unique(array_map('intval', array_keys($notesSaisies))));
        $etudiantsAutorises = DB::table('etudiant_module')
            ->where('module_id', $module->id)
            ->where('annee_academique_id', $annee->id)
            ->whereIn('etudiant_id', $identifiantsEtudiants)
            ->pluck('etudiant_id')->map(fn ($id) => (int) $id)->all();

        if (count($etudiantsAutorises) !== count($identifiantsEtudiants)) {
            throw ValidationException::withMessages(['notes' => 'La feuille contient un étudiant hors de ce niveau ou de cette année académique.']);
        }

        if ($request->filled('feuille_note_id') && ! FeuilleNote::whereKey($request->feuille_note_id)
            ->where('module_id', $module->id)->where('annee_academique_id', $annee->id)->exists()) {
            throw ValidationException::withMessages(['feuille_note_id' => 'Le scan choisi n’appartient pas à ce module ou à cette année.']);
        }

        $soumettre = $request->input('action') === 'soumettre';
        $nb = 0;
        $ignorees = 0;

        DB::transaction(function () use ($notesSaisies, $module, $annee, $request, $soumettre, &$nb, &$ignorees) {
            foreach ($notesSaisies as $etudiantId => $valeurs) {
                $valeurs = array_map(fn ($v) => $v === '' || $v === null ? null : (float) str_replace(',', '.', $v), $valeurs);
                $sansNote = count(array_filter($valeurs, fn ($v) => $v !== null)) === 0;

                $cles = [
                    'etudiant_id' => (int) $etudiantId,
                    'module_id' => $module->id,
                    'annee_academique_id' => $annee->id,
                    'session' => $request->session,
                ];
                $note = Note::where($cles)->lockForUpdate()->firstOrNew($cles);

                if ($note->exists && ! $note->modifiable()) {
                    $ignorees++;

                    continue;
                }

                if (! $note->exists && $sansNote) {
                    continue;
                }

                if ($soumettre && ($sansNote || ($valeurs['examen'] ?? null) === null)) {
                    throw ValidationException::withMessages([
                        "notes.$etudiantId.examen" => 'Une note d’examen est nécessaire pour soumettre cette ligne.',
                    ]);
                }

                $avant = $note->exists ? $note->only(['note_devoir', 'note_tp', 'note_cc', 'note_examen']) : null;
                $note->fill([
                    'note_devoir' => $valeurs['devoir'] ?? null,
                    'note_tp' => $valeurs['tp'] ?? null,
                    'note_cc' => $valeurs['cc'] ?? null,
                    'note_examen' => $valeurs['examen'] ?? null,
                    'feuille_note_id' => $request->filled('feuille_note_id') ? $request->feuille_note_id : $note->feuille_note_id,
                    'saisi_par' => auth()->id(),
                    'statut' => $soumettre ? 'soumis' : 'brouillon',
                    'motif_rejet' => $soumettre ? null : $note->motif_rejet,
                    'corrige_manuellement' => true,
                ])->save();

                Audit::log(
                    $soumettre ? 'soumission_note' : ($avant ? 'modification_note' : 'saisie_note'),
                    $note,
                    $avant,
                    $note->only(['note_devoir', 'note_tp', 'note_cc', 'note_examen', 'moyenne'])
                );
                $nb++;
            }

            if ($soumettre && $nb === 0 && $ignorees === 0) {
                throw ValidationException::withMessages([
                    'notes' => 'Saisissez au moins une note complète (avec examen) avant de soumettre.',
                ]);
            }

            if ($request->filled('feuille_note_id') && $nb > 0) {
                FeuilleNote::whereKey($request->feuille_note_id)->update(['statut_ocr' => 'termine']);
                FeuilleNote::synchroniserStatut((int) $request->feuille_note_id);
            }
        });

        $destination = $request->filled('return_to_etudiant_id')
            ? route('notes.index', ['etudiant_id' => $request->return_to_etudiant_id, 'session' => $request->session])
            : route('notes.index', ['module_id' => $request->module_id, 'session' => $request->session]);

        return redirect($destination)
            ->with('success', ($soumettre ? "$nb note(s) enregistrée(s) et soumise(s) à validation." : "$nb note(s) enregistrée(s) en brouillon.")
                .($ignorees ? " $ignorees note(s) non modifiable(s) ignorée(s)." : ''));
    }
}
