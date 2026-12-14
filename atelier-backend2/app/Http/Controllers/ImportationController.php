<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use App\Models\Semestre;
use App\Support\Audit;
use App\Support\OcrExtractor;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Dépôt, extraction OCR intelligente et gestion des feuilles de notes scannées (PDF, JPG, PNG)
class ImportationController extends Controller
{
    public function index(Request $request)
    {
        $role = auth()->user()->role;
        $recherche = $request->recherche
            ? str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $request->recherche)
            : null;

        return view('importation.index', [
            'departements' => Departement::orderBy('nom')->get(),
            'filieres' => Filiere::when($role === 'chef_filiere', fn ($q) => $q->where('responsable_id', auth()->id()))
                ->orderBy('nom')->get(),
            'semestres' => Semestre::with('niveau.filiere')->orderBy('code')->get(),
            'modules' => Module::with('filiere.departement', 'semestre.niveau')
                ->where('statut', 'actif')->where('cloture', false)
                ->when($role === 'enseignant', fn ($query) => $query->where('responsable_id', auth()->id()))
                ->when($role === 'chef_filiere', fn ($query) => $query->whereHas('filiere', fn ($filiere) => $filiere->where('responsable_id', auth()->id())))
                ->orderBy('code')->get(),
            'feuilles' => FeuilleNote::with('module.filiere', 'enseignant')
                ->when($role === 'enseignant', fn ($query) => $query->whereHas('module', fn ($module) => $module->where('responsable_id', auth()->id())))
                ->when($role === 'chef_filiere', fn ($query) => $query->whereHas('module.filiere', fn ($filiere) => $filiere->where('responsable_id', auth()->id())))
                ->when($recherche, fn ($q, $r) => $q->where(fn ($sub) => $sub->where('nom_fichier', 'like', "%$r%")
                    ->orWhereHas('module', fn ($m) => $m->where('code', 'like', "%$r%")->orWhere('intitule', 'like', "%$r%"))))
                ->when($request->statut, fn ($q, $s) => $q->where('statut', $s))
                ->when($request->statut_ocr, fn ($q, $s) => $q->where('statut_ocr', $s))
                ->latest()->paginate(10)->withQueryString(),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'module_id' => 'required|exists:modules,id',
            'session' => 'required|in:normale,rattrapage',
            'source' => 'nullable|in:upload,scanner,mobile',
            'date_examen' => 'nullable|date',
            'fichiers' => 'required|array|min:1',
            'fichiers.*' => 'file|mimes:pdf,jpg,jpeg,png|max:25600',
        ], ['fichiers.required' => 'Choisissez au moins un fichier.']);

        $module = Module::with('semestre')
            ->whereKey($request->module_id)
            ->where('statut', 'actif')
            ->where('cloture', false)
            ->firstOrFail();

        if (auth()->user()->role === 'enseignant' && (int) $module->responsable_id !== (int) auth()->id()) {
            abort(403);
        }

        $annee = AnneeAcademique::courante();

        if (! $annee) {
            return back()->withInput()->withErrors(['annee_academique_id' => 'Aucune année académique n’est configurée.']);
        }

        $source = $request->input('source', 'upload');
        $ocrReussis = 0;

        foreach ($request->file('fichiers') as $fichier) {
            // Rangement chiffré par année académique / module
            $extension = strtolower($fichier->getClientOriginalExtension() ?: ($fichier->guessExtension() ?? 'pdf'));
            $extension = match ($extension) {
                'jpeg', 'jpg' => 'jpg',
                'png' => 'png',
                default => 'pdf',
            };
            $contenuBrut = $fichier->get();
            $chemin = "scans/{$annee->libelle}/module-{$request->module_id}/".Str::random(40).".{$extension}.enc";
            Storage::disk('local')->put($chemin, Crypt::encrypt($contenuBrut));

            // Extraction OCR automatique non bloquante si du texte exploitable est présent
            $extraction = OcrExtractor::extraireTexte($contenuBrut, $extension);
            $statutOcr = 'en_attente';
            $texteOcr = null;
            $donneesOcr = null;

            if ($extraction['texte'] !== '') {
                $texteOcr = $extraction['texte'];
                $donneesOcr = OcrExtractor::analyserFeuille($texteOcr, $module, $annee);
                $statutOcr = 'termine';
                $ocrReussis++;
            }

            $feuille = FeuilleNote::create([
                'module_id' => $request->module_id,
                'annee_academique_id' => $annee->id,
                'enseignant_id' => auth()->id(),
                'session' => $request->session,
                'date_examen' => $request->date_examen,
                'nom_fichier' => $fichier->getClientOriginalName(),
                'chemin_fichier' => $chemin,
                'type_fichier' => $extension,
                'taille' => $fichier->getSize(),
                'source' => $source,
                'chiffre' => true,
                'statut_ocr' => $statutOcr,
                'texte_ocr' => $texteOcr,
                'donnees_ocr' => $donneesOcr,
                'statut' => 'brouillon',
            ]);
            Audit::log('import_scan', $feuille, null, [
                'fichier' => $feuille->nom_fichier,
                'source' => $source,
                'statut_ocr' => $statutOcr,
            ]);
        }

        $msg = count($request->file('fichiers')).' fichier(s) chiffré(s) et importé(s).';
        if ($ocrReussis > 0) {
            $msg .= " {$ocrReussis} feuille(s) analysée(s) automatiquement par OCR.";
        } else {
            $msg .= ' Lancez l’assistant OCR ou saisissez les notes à partir du scan.';
        }

        return back()->with('success', $msg);
    }

    public function ocr(Request $request, FeuilleNote $feuille)
    {
        abort_unless($this->peutDeposerSurModule($feuille->module), 403);

        $donnees = $request->validate([
            'statut_ocr' => 'required|in:en_attente,termine,erreur',
            'message_erreur' => 'nullable|string|max:255',
        ]);

        $avant = $feuille->only(['statut_ocr', 'message_erreur']);
        $feuille->update([
            'statut_ocr' => $donnees['statut_ocr'],
            'message_erreur' => $donnees['statut_ocr'] === 'erreur'
                ? ($donnees['message_erreur'] ?: 'Scan signalé comme illisible.')
                : null,
        ]);
        Audit::log('ocr_statut', $feuille, $avant, $feuille->only(['statut_ocr', 'message_erreur']));

        return back()->with('success', 'Statut OCR du scan mis à jour.');
    }

    // Interface de revue et correction manuelle assistée de l'OCR
    public function assistantOcr(FeuilleNote $feuille)
    {
        $feuille->load('module.semestre.niveau', 'module.filiere', 'enseignant');
        abort_unless($this->peutAccederAuModule($feuille->module), 403);

        $annee = AnneeAcademique::find($feuille->annee_academique_id) ?? AnneeAcademique::courante();
        $etudiants = Etudiant::where('niveau_id', $feuille->module->semestre->niveau_id)
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->orderBy('nom')->orderBy('prenom')
            ->get();

        return view('importation.ocr', [
            'feuille' => $feuille,
            'etudiants' => $etudiants,
            'peutEditer' => $this->peutDeposerSurModule($feuille->module),
        ]);
    }

    // Lance l'extraction OCR automatique ou ré-analyse un texte OCR corrigé
    public function analyserOcr(Request $request, FeuilleNote $feuille)
    {
        $feuille->load('module.semestre');
        abort_unless($this->peutDeposerSurModule($feuille->module), 403);

        $request->validate([
            'texte_ocr' => 'nullable|string|max:65000',
        ]);

        $annee = AnneeAcademique::find($feuille->annee_academique_id) ?? AnneeAcademique::courante();
        $texte = trim((string) $request->input('texte_ocr', ''));
        $messageErreur = null;

        if ($texte === '') {
            if (! Storage::disk('local')->exists($feuille->chemin_fichier)) {
                return back()->with('erreur', 'Fichier source introuvable sur le disque.');
            }
            $contenu = $this->lireContenuDechiffre($feuille);
            $extraction = OcrExtractor::extraireTexte($contenu, $feuille->type_fichier);
            $texte = $extraction['texte'];
            $messageErreur = $extraction['erreur'];
        }

        if ($texte === '') {
            $feuille->update([
                'statut_ocr' => 'en_attente',
                'message_erreur' => $messageErreur,
            ]);

            return back()->with('erreur', $messageErreur ?? 'Aucun texte extrait automatiquement. Collez les lignes relevées ci-dessous pour la détection structurée.');
        }

        $analyse = OcrExtractor::analyserFeuille($texte, $feuille->module, $annee);
        $feuille->update([
            'statut_ocr' => 'termine',
            'texte_ocr' => $texte,
            'donnees_ocr' => $analyse,
            'message_erreur' => null,
        ]);

        Audit::log('ocr_analyse', $feuille, null, [
            'total_lignes' => $analyse['resume']['total'],
            'reconnus' => $analyse['resume']['reconnus'],
        ]);

        return back()->with('success', "Analyse OCR terminée : {$analyse['resume']['total']} ligne(s) détectée(s), {$analyse['resume']['reconnus']} prête(s).");
    }

    // Convertit les résultats OCR (éventuellement corrigés manuellement) en feuille de notes numérique structurée
    public function appliquerOcr(Request $request, FeuilleNote $feuille)
    {
        $feuille->load('module.semestre');
        abort_unless($this->peutDeposerSurModule($feuille->module), 403);

        $donnees = $request->validate([
            'action' => 'required|in:brouillon,soumettre',
            'lignes' => 'required|array|min:1',
            'lignes.*.etudiant_id' => 'nullable|integer|exists:etudiants,id',
            'lignes.*.devoir' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'lignes.*.tp' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'lignes.*.cc' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
            'lignes.*.examen' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:20'],
        ]);

        $annee = AnneeAcademique::find($feuille->annee_academique_id) ?? AnneeAcademique::courante();
        if (! $annee) {
            throw ValidationException::withMessages(['annee' => 'Aucune année académique configurée.']);
        }

        $soumettre = $donnees['action'] === 'soumettre';
        $nb = 0;

        DB::transaction(function () use ($donnees, $feuille, $annee, $soumettre, &$nb) {
            foreach ($donnees['lignes'] as $ligne) {
                if (empty($ligne['etudiant_id'])) {
                    continue;
                }

                $etudiant = Etudiant::whereKey((int) $ligne['etudiant_id'])
                    ->where('niveau_id', $feuille->module->semestre->niveau_id)
                    ->where('annee_academique_id', $annee->id)
                    ->first();

                if (! $etudiant) {
                    continue;
                }

                $devoir = $ligne['devoir'] !== '' && $ligne['devoir'] !== null ? (float) $ligne['devoir'] : null;
                $tp = $ligne['tp'] !== '' && $ligne['tp'] !== null ? (float) $ligne['tp'] : null;
                $cc = $ligne['cc'] !== '' && $ligne['cc'] !== null ? (float) $ligne['cc'] : null;
                $examen = $ligne['examen'] !== '' && $ligne['examen'] !== null ? (float) $ligne['examen'] : null;

                if ($devoir === null && $tp === null && $cc === null && $examen === null) {
                    continue;
                }

                if ($soumettre && $examen === null) {
                    throw ValidationException::withMessages([
                        'lignes' => "Note d'examen requise pour {$etudiant->nom_complet} lors de la soumission.",
                    ]);
                }

                $cles = [
                    'etudiant_id' => $etudiant->id,
                    'module_id' => $feuille->module_id,
                    'annee_academique_id' => $annee->id,
                    'session' => $feuille->session,
                ];
                $note = Note::where($cles)->lockForUpdate()->firstOrNew($cles);

                if ($note->exists && ! $note->modifiable()) {
                    continue;
                }

                $avant = $note->exists ? $note->only(['note_devoir', 'note_tp', 'note_cc', 'note_examen']) : null;
                $note->fill([
                    'note_devoir' => $devoir,
                    'note_tp' => $tp,
                    'note_cc' => $cc,
                    'note_examen' => $examen,
                    'feuille_note_id' => $feuille->id,
                    'saisi_par' => auth()->id(),
                    'statut' => $soumettre ? 'soumis' : 'brouillon',
                    'motif_rejet' => $soumettre ? null : $note->motif_rejet,
                    'corrige_manuellement' => true,
                ])->save();

                Audit::log('conversion_ocr_note', $note, $avant, $note->only(['note_devoir', 'note_tp', 'note_cc', 'note_examen', 'moyenne']));
                $nb++;
            }

            if ($nb > 0) {
                $feuille->update(['statut_ocr' => 'termine']);
                FeuilleNote::synchroniserStatut($feuille->id);
            }
        });

        if ($nb === 0) {
            return back()->with('erreur', 'Aucune ligne valide avec un étudiant associé et au moins une note.');
        }

        return redirect()->route('notes.index', [
            'module_id' => $feuille->module_id,
            'session' => $feuille->session,
            'feuille' => $feuille->id,
        ])->with('success', "{$nb} note(s) convertie(s) depuis l'assistant OCR.");
    }

    // Affiche le scan déchiffré dans le navigateur
    public function fichier(FeuilleNote $feuille)
    {
        abort_unless($this->peutAccederAuModule($feuille->module()->with('filiere')->firstOrFail()), 404);
        abort_unless(Storage::disk('local')->exists($feuille->chemin_fichier), 404);

        $contenu = $this->lireContenuDechiffre($feuille);

        $mime = match ($feuille->type_fichier) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            default => 'image/jpeg',
        };
        $nom = str_replace(['"', "\r", "\n"], '', $feuille->nom_fichier);

        return response($contenu, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
        ]);
    }

    public function destroy(FeuilleNote $feuille)
    {
        abort_unless($this->peutDeposerSurModule($feuille->module), 403);

        if ($feuille->statut !== 'brouillon' || Note::where('feuille_note_id', $feuille->id)->exists()) {
            return back()->with('erreur', 'Suppression refusée : ce scan est associé à des notes.');
        }

        if (Storage::disk('local')->exists($feuille->chemin_fichier)) {
            if (! Storage::disk('local')->delete($feuille->chemin_fichier)) {
                return back()->with('erreur', 'Le fichier n’a pas pu être supprimé du stockage.');
            }
        }

        Audit::log('suppression', $feuille, ['fichier' => $feuille->nom_fichier]);
        $feuille->delete();

        return back()->with('success', 'Le scan a été supprimé.');
    }

    private function lireContenuDechiffre(FeuilleNote $feuille): string
    {
        $contenu = Storage::disk('local')->get($feuille->chemin_fichier);
        if ($feuille->chiffre) {
            try {
                return Crypt::decrypt($contenu);
            } catch (DecryptException) {
                return $contenu;
            }
        }

        return $contenu;
    }

    private function peutDeposerSurModule(Module $module): bool
    {
        return auth()->user()->role === 'scolarite'
            || (auth()->user()->role === 'enseignant' && (int) $module->responsable_id === (int) auth()->id());
    }

    private function peutAccederAuModule(Module $module): bool
    {
        return match (auth()->user()->role) {
            'administrateur', 'scolarite' => true,
            'enseignant' => (int) $module->responsable_id === (int) auth()->id(),
            'chef_filiere' => (int) $module->filiere?->responsable_id === (int) auth()->id(),
            default => false,
        };
    }
}
