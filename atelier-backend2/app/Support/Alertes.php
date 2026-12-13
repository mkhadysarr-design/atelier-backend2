<?php

namespace App\Support;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Module;
use App\Models\Note;
use App\Models\User;

class Alertes
{
    public static function pourUtilisateur(User $user): array
    {
        $role = $user->role;
        $annee = AnneeAcademique::courante();

        $scopeModules = fn ($query) => $query
            ->when($role === 'enseignant', fn ($q) => $q->where('responsable_id', $user->id))
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('responsable_id', $user->id)));

        $scopeParModule = fn ($query) => $query
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->when($role === 'enseignant', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('responsable_id', $user->id)))
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('responsable_id', $user->id)));

        $alertes = [];
        $modulesActifs = $scopeModules(Module::with('semestre')->where('statut', 'actif'))->get();

        foreach ($modulesActifs as $module) {
            if (! $module->semestre) {
                continue;
            }

            if (! $module->cloture) {
                $nbEtudiants = Etudiant::where('niveau_id', $module->semestre->niveau_id)
                    ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                    ->count();
                $nbNotes = Note::where('module_id', $module->id)
                    ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                    ->where('session', 'normale')
                    ->distinct('etudiant_id')
                    ->count('etudiant_id');

                if ($nbEtudiants > $nbNotes) {
                    $alertes[] = [
                        'type' => 'warning',
                        'titre' => 'Notes manquantes',
                        'message' => "Module {$module->code} — {$module->intitule} : ".($nbEtudiants - $nbNotes).' note(s) non saisie(s).',
                        'lien' => route('notes.index', ['module_id' => $module->id]),
                    ];
                }
            }

            $nbRejetees = Note::where('module_id', $module->id)
                ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                ->where('statut', 'rejete')
                ->count();
            if ($nbRejetees > 0) {
                $alertes[] = [
                    'type' => 'warning',
                    'titre' => 'Notes rejetées',
                    'message' => "Module {$module->code} : {$nbRejetees} note(s) rejetée(s) à corriger.",
                    'lien' => route('validation.index', ['statut' => 'rejete', 'module_id' => $module->id]),
                ];
            }

            $moyenne = Note::where('module_id', $module->id)
                ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                ->avg('moyenne');
            if ($moyenne !== null && $moyenne < 8) {
                $alertes[] = [
                    'type' => 'error',
                    'titre' => 'Moyenne critique',
                    'message' => "Module {$module->code} : la moyenne est de ".number_format($moyenne, 2, ',', ' ').'/20.',
                    'lien' => route('validation.index', ['statut' => 'tous', 'module_id' => $module->id]),
                ];
            }
        }

        foreach ($scopeParModule(FeuilleNote::where('statut_ocr', 'erreur'))->get() as $feuille) {
            $alertes[] = [
                'type' => 'error',
                'titre' => 'Fichier illisible',
                'message' => "Le scan « {$feuille->nom_fichier} » doit être renumérisé.",
                'lien' => route('importation.index'),
            ];
        }

        return $alertes;
    }
}
