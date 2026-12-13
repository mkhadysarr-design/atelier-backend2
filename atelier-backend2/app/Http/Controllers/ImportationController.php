<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\FeuilleNote;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use App\Models\Semestre;
use App\Support\Audit;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Dépôt des feuilles de notes scannées (PDF, JPG, PNG)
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

        foreach ($request->file('fichiers') as $fichier) {
            // Rangement chiffré par année académique / module
            $extension = strtolower($fichier->getClientOriginalExtension() ?: ($fichier->guessExtension() ?? 'pdf'));
            $extension = match ($extension) {
                'jpeg', 'jpg' => 'jpg',
                'png' => 'png',
                default => 'pdf',
            };
            $chemin = "scans/{$annee->libelle}/module-{$request->module_id}/".Str::random(40).".{$extension}.enc";
            Storage::disk('local')->put($chemin, Crypt::encrypt($fichier->get()));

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
                'statut_ocr' => 'en_attente',
                'statut' => 'brouillon',
            ]);
            Audit::log('import_scan', $feuille, null, ['fichier' => $feuille->nom_fichier, 'source' => $source]);
        }

        return back()->with('success', count($request->file('fichiers')).' fichier(s) chiffré(s) et importé(s). Saisissez maintenant les notes à partir du scan.');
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

    // Affiche le scan déchiffré dans le navigateur
    public function fichier(FeuilleNote $feuille)
    {
        abort_unless($this->peutAccederAuModule($feuille->module()->with('filiere')->firstOrFail()), 404);
        abort_unless(Storage::disk('local')->exists($feuille->chemin_fichier), 404);

        $contenu = Storage::disk('local')->get($feuille->chemin_fichier);
        if ($feuille->chiffre) {
            try {
                $contenu = Crypt::decrypt($contenu);
            } catch (DecryptException) {
                // Fallback pour d'éventuels fichiers historiques non chiffrés
            }
        }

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
