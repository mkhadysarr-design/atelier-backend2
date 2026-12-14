<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use Illuminate\Http\Request;

/**
 * Portail Scolarité / Département :
 * - Contrôle global des notes par filière
 * - Identification des modules non clôturés
 * - Préparation des procès-verbaux et bulletins
 */
class PortailScolariteController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = auth()->user();
        $role = $user->role;
        $anneeId = $request->integer('annee_academique_id');
        $annee = $anneeId ? AnneeAcademique::find($anneeId) : AnneeAcademique::courante();

        $filieres = Filiere::with(['departement', 'responsable', 'niveaux.semestres.modules.responsable'])
            ->when($role === 'chef_filiere', fn ($q) => $q->where('responsable_id', $user->id))
            ->orderBy('nom')
            ->get();

        $resumeFilieres = [];
        $modulesNonClotures = [];

        foreach ($filieres as $filiere) {
            $modules = Module::with('semestre.niveau', 'responsable')
                ->where('filiere_id', $filiere->id)
                ->where('statut', 'actif')
                ->orderBy('code')
                ->get();

            $attendues = 0;
            $saisies = 0;
            $soumises = 0;
            $validees = 0;
            $verrouillees = 0;
            $rejetees = 0;
            $clotures = 0;

            foreach ($modules as $module) {
                if (! $module->semestre) {
                    continue;
                }

                $nbEtudiants = Etudiant::where('niveau_id', $module->semestre->niveau_id)
                    ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                    ->count();

                $notes = Note::where('module_id', $module->id)
                    ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                    ->where('session', 'normale')
                    ->get();

                $attendues += $nbEtudiants;
                $saisies += $notes->count();
                $soumises += $notes->where('statut', 'soumis')->count();
                $validees += $notes->where('statut', 'valide')->count();
                $verrouillees += $notes->where('statut', 'verrouille')->count();
                $rejetees += $notes->where('statut', 'rejete')->count();

                if ($module->cloture) {
                    $clotures++;
                } else {
                    $prets = $nbEtudiants > 0
                        && $notes->count() >= $nbEtudiants
                        && $notes->every(fn (Note $n) => in_array($n->statut, ['valide', 'verrouille'], true));

                    $modulesNonClotures[] = [
                        'module' => $module,
                        'filiere' => $filiere,
                        'attendues' => $nbEtudiants,
                        'saisies' => $notes->count(),
                        'soumises' => $notes->where('statut', 'soumis')->count(),
                        'validees' => $notes->whereIn('statut', ['valide', 'verrouille'])->count(),
                        'rejetees' => $notes->where('statut', 'rejete')->count(),
                        'pret_cloture' => $prets,
                    ];
                }
            }

            $tauxValidation = $attendues > 0 ? round((($validees + $verrouillees) / $attendues) * 100, 1) : 0;

            $resumeFilieres[] = [
                'filiere' => $filiere,
                'nb_modules' => $modules->count(),
                'clotures' => $clotures,
                'non_clotures' => $modules->count() - $clotures,
                'attendues' => $attendues,
                'saisies' => $saisies,
                'soumises' => $soumises,
                'validees' => $validees + $verrouillees,
                'rejetees' => $rejetees,
                'taux_validation' => $tauxValidation,
                'semestres' => $filiere->niveaux->flatMap->semestres->values(),
            ];
        }

        return view('scolarite.index', [
            'annee' => $annee,
            'annees' => AnneeAcademique::orderByDesc('libelle')->get(),
            'resumeFilieres' => $resumeFilieres,
            'modulesNonClotures' => $modulesNonClotures,
        ]);
    }
}
