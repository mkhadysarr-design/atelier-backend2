<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use Illuminate\Http\Request;

class RechercheController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'etudiant' => 'nullable|string|max:100',
            'departement_id' => 'nullable|integer|exists:departements,id',
            'filiere_id' => 'nullable|integer|exists:filieres,id',
            'module_id' => 'nullable|integer|exists:modules,id',
            'annee_academique_id' => 'nullable|integer|exists:annees_academiques,id',
            'session' => 'nullable|in:normale,rattrapage',
            'date_debut' => 'nullable|date',
            'date_fin' => 'nullable|date',
        ]);

        $terme = trim((string) $request->query('q', ''));
        $etudiantTerm = trim((string) $request->query('etudiant', ''));
        $echappe = fn (string $v) => str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $v);

        $user = auth()->user();
        $role = $user->role;

        $departementId = $request->integer('departement_id') ?: null;
        $filiereId = $request->integer('filiere_id') ?: null;
        $moduleId = $request->integer('module_id') ?: null;
        $anneeId = $request->integer('annee_academique_id') ?: null;
        $session = $request->query('session');
        $dateDebut = $request->query('date_debut');
        $dateFin = $request->query('date_fin');

        $aUnFiltre = $terme !== '' || $etudiantTerm !== '' || $departementId || $filiereId || $moduleId || $anneeId || $session || $dateDebut || $dateFin;

        $etudiants = collect();
        $modules = collect();
        $feuilles = collect();
        $notes = collect();

        if ($aUnFiltre) {
            if (in_array($role, ['administrateur', 'scolarite', 'chef_filiere'], true)) {
                $termeEtu = $etudiantTerm !== '' ? $etudiantTerm : $terme;
                $etudiants = Etudiant::with('niveau.filiere.departement', 'annee')
                    ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('niveau.filiere', fn ($f) => $f->where('responsable_id', $user->id)))
                    ->when($termeEtu !== '', function ($q) use ($termeEtu, $echappe) {
                        $e = $echappe($termeEtu);
                        $q->where(fn ($sub) => $sub->where('matricule', 'like', "%$e%")
                            ->orWhere('nom', 'like', "%$e%")
                            ->orWhere('prenom', 'like', "%$e%"));
                    })
                    ->when($departementId, fn ($q) => $q->whereHas('niveau.filiere', fn ($f) => $f->where('departement_id', $departementId)))
                    ->when($filiereId, fn ($q) => $q->whereHas('niveau', fn ($n) => $n->where('filiere_id', $filiereId)))
                    ->when($anneeId, fn ($q) => $q->where('annee_academique_id', $anneeId))
                    ->orderBy('nom')->limit(20)->get();
            }

            $modules = Module::with('filiere.departement', 'semestre.niveau')
                ->when($role === 'enseignant', fn ($q) => $q->where('responsable_id', $user->id))
                ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('responsable_id', $user->id)))
                ->when($terme !== '', function ($q) use ($terme, $echappe) {
                    $e = $echappe($terme);
                    $q->where(fn ($sub) => $sub->where('code', 'like', "%$e%")->orWhere('intitule', 'like', "%$e%"));
                })
                ->when($departementId, fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('departement_id', $departementId)))
                ->when($filiereId, fn ($q) => $q->where('filiere_id', $filiereId))
                ->when($moduleId, fn ($q) => $q->where('id', $moduleId))
                ->orderBy('code')->limit(20)->get();

            $feuilles = FeuilleNote::with('module.filiere.departement', 'annee')
                ->when($role === 'enseignant', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('responsable_id', $user->id)))
                ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('responsable_id', $user->id)))
                ->when($terme !== '', function ($q) use ($terme, $echappe) {
                    $e = $echappe($terme);
                    $q->where(fn ($sub) => $sub->where('nom_fichier', 'like', "%$e%")
                        ->orWhere('texte_ocr', 'like', "%$e%")
                        ->orWhereHas('module', fn ($m) => $m->where('code', 'like', "%$e%")->orWhere('intitule', 'like', "%$e%")));
                })
                ->when($departementId, fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('departement_id', $departementId)))
                ->when($filiereId, fn ($q) => $q->whereHas('module', fn ($m) => $m->where('filiere_id', $filiereId)))
                ->when($moduleId, fn ($q) => $q->where('module_id', $moduleId))
                ->when($anneeId, fn ($q) => $q->where('annee_academique_id', $anneeId))
                ->when($session, fn ($q) => $q->where('session', $session))
                ->when($dateDebut, fn ($q) => $q->whereDate('date_examen', '>=', $dateDebut))
                ->when($dateFin, fn ($q) => $q->whereDate('date_examen', '<=', $dateFin))
                ->latest()->limit(20)->get();

            $notes = Note::with('etudiant', 'module.filiere.departement', 'feuilleNote')
                ->when($role === 'enseignant', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('responsable_id', $user->id)))
                ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('responsable_id', $user->id)))
                ->when($etudiantTerm !== '' || $terme !== '', function ($q) use ($etudiantTerm, $terme, $echappe) {
                    $e = $echappe($etudiantTerm !== '' ? $etudiantTerm : $terme);
                    $q->where(fn ($sub) => $sub->whereHas('etudiant', fn ($et) => $et->where('matricule', 'like', "%$e%")
                        ->orWhere('nom', 'like', "%$e%")->orWhere('prenom', 'like', "%$e%"))
                        ->orWhereHas('module', fn ($m) => $m->where('code', 'like', "%$e%")->orWhere('intitule', 'like', "%$e%")));
                })
                ->when($departementId, fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('departement_id', $departementId)))
                ->when($filiereId, fn ($q) => $q->whereHas('module', fn ($m) => $m->where('filiere_id', $filiereId)))
                ->when($moduleId, fn ($q) => $q->where('module_id', $moduleId))
                ->when($anneeId, fn ($q) => $q->where('annee_academique_id', $anneeId))
                ->when($session, fn ($q) => $q->where('session', $session))
                ->when($dateDebut || $dateFin, function ($q) use ($dateDebut, $dateFin) {
                    $q->whereHas('feuilleNote', function ($fn) use ($dateDebut, $dateFin) {
                        $fn->when($dateDebut, fn ($d) => $d->whereDate('date_examen', '>=', $dateDebut))
                            ->when($dateFin, fn ($d) => $d->whereDate('date_examen', '<=', $dateFin));
                    });
                })
                ->latest('updated_at')->limit(25)->get();
        }

        return view('recherche.index', [
            'terme' => $terme,
            'etudiants' => $etudiants,
            'modules' => $modules,
            'feuilles' => $feuilles,
            'notes' => $notes,
            'departements' => Departement::orderBy('nom')->get(),
            'filieres' => Filiere::when($role === 'chef_filiere', fn ($q) => $q->where('responsable_id', $user->id))->orderBy('nom')->get(),
            'listeModules' => Module::when($role === 'enseignant', fn ($q) => $q->where('responsable_id', $user->id))
                ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('responsable_id', $user->id)))
                ->orderBy('code')->get(),
            'annees' => AnneeAcademique::orderByDesc('libelle')->get(),
        ]);
    }
}
