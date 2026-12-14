<?php

namespace App\Support;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Module;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
                        'categorie' => 'note_manquante',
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
                    'categorie' => 'rejet',
                    'titre' => 'Notes rejetées',
                    'message' => "Module {$module->code} : {$nbRejetees} note(s) rejetée(s) à corriger.",
                    'lien' => route('validation.index', ['statut' => 'rejete', 'module_id' => $module->id]),
                ];
            }

            // Incohérence : notes avec CC/Devoir/TP mais sans examen alors que le module a d'autres notes soumises, ou écart CC/Examen > 10 pts
            $notesModule = Note::where('module_id', $module->id)
                ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                ->get();

            $nbSansExamen = $notesModule->filter(fn (Note $n) => $n->note_examen === null
                && ($n->note_devoir !== null || $n->note_tp !== null || $n->note_cc !== null))->count();
            if ($nbSansExamen > 0) {
                $alertes[] = [
                    'type' => 'warning',
                    'categorie' => 'incoherence',
                    'titre' => 'Incohérence de saisie',
                    'message' => "Module {$module->code} : {$nbSansExamen} ligne(s) ont un contrôle continu sans note d’examen.",
                    'lien' => route('notes.index', ['module_id' => $module->id]),
                ];
            }

            $nbEcarts = $notesModule->filter(function (Note $n) {
                $continu = collect([$n->note_devoir, $n->note_tp, $n->note_cc])->filter(fn ($v) => $v !== null);

                return $continu->isNotEmpty() && $n->note_examen !== null && abs((float) $continu->avg() - (float) $n->note_examen) >= 10;
            })->count();
            if ($nbEcarts > 0) {
                $alertes[] = [
                    'type' => 'error',
                    'categorie' => 'incoherence',
                    'titre' => 'Écart critique CC / Examen',
                    'message' => "Module {$module->code} : {$nbEcarts} note(s) présentent un écart >= 10 pts entre CC et examen.",
                    'lien' => route('validation.index', ['statut' => 'tous', 'module_id' => $module->id]),
                ];
            }

            $moyenne = $notesModule->whereNotNull('moyenne')->avg('moyenne');
            if ($moyenne !== null && $moyenne < 8) {
                $alertes[] = [
                    'type' => 'error',
                    'categorie' => 'moyenne_critique',
                    'titre' => 'Moyenne critique',
                    'message' => "Module {$module->code} : la moyenne est de ".number_format($moyenne, 2, ',', ' ').'/20.',
                    'lien' => route('validation.index', ['statut' => 'tous', 'module_id' => $module->id]),
                ];
            }
        }

        // Doublons potentiels d'étudiants (même nom + prénom dans le même niveau/année) pour admin/scolarité/chef
        if (in_array($role, ['administrateur', 'scolarite', 'chef_filiere'], true)) {
            $doublonsEtudiants = DB::table('etudiants')
                ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
                ->select('nom', 'prenom', 'niveau_id', DB::raw('COUNT(*) as total'))
                ->groupBy('nom', 'prenom', 'niveau_id')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            foreach ($doublonsEtudiants as $d) {
                $alertes[] = [
                    'type' => 'warning',
                    'categorie' => 'doublon',
                    'titre' => 'Doublon étudiant potentiel',
                    'message' => "{$d->prenom} {$d->nom} apparaît {$d->total} fois dans le même niveau.",
                    'lien' => route('etudiants.index', ['recherche' => $d->nom]),
                ];
            }
        }

        // Doublons de feuilles scannées (même nom de fichier, module et session)
        $doublonsScans = $scopeParModule(FeuilleNote::query())
            ->select('module_id', 'session', 'nom_fichier', DB::raw('COUNT(*) as total'))
            ->groupBy('module_id', 'session', 'nom_fichier')
            ->havingRaw('COUNT(*) > 1')
            ->get();
        foreach ($doublonsScans as $ds) {
            $alertes[] = [
                'type' => 'warning',
                'categorie' => 'doublon',
                'titre' => 'Scan en doublon',
                'message' => "Le fichier « {$ds->nom_fichier} » a été importé {$ds->total} fois.",
                'lien' => route('importation.index', ['recherche' => $ds->nom_fichier]),
            ];
        }

        foreach ($scopeParModule(FeuilleNote::where('statut_ocr', 'erreur'))->get() as $feuille) {
            $alertes[] = [
                'type' => 'error',
                'categorie' => 'fichier_corrompu',
                'titre' => 'Fichier illisible',
                'message' => "Le scan « {$feuille->nom_fichier} » doit être renumérisé.",
                'lien' => route('importation.index'),
            ];
        }

        return $alertes;
    }
}
