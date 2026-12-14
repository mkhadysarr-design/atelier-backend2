<?php

namespace Database\Seeders;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Semestre;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Comptes de test + données de démonstration (L3 Génie Logiciel, S5 et S6)
// Mot de passe de tous les comptes de test : Uahb@2026
class DemoSeeder extends Seeder
{
    public const MOT_DE_PASSE = 'Uahb@2026';

    public function run(): void
    {
        $departementId = \App\Models\Departement::where('code', 'INFO')->value('id');

        // 1. Comptes (un par rôle)
        $comptes = [
            ['admin@uahb.sn', 'Admin', 'PRINCIPAL', 'administrateur'],
            ['scolarite@uahb.sn', 'Awa', 'DIOP', 'scolarite'],
            ['chef.gl@uahb.sn', 'Moussa', 'NDIAYE', 'chef_filiere'],
            ['enseignant@uahb.sn', 'Fatou', 'SARR', 'enseignant'],
        ];
        $users = [];
        foreach ($comptes as [$email, $prenom, $nom, $role]) {
            $users[$role] = User::firstOrCreate(['email' => $email], [
                'prenom' => $prenom, 'nom' => $nom, 'role' => $role,
                'departement_id' => $departementId, 'password' => self::MOT_DE_PASSE, 'actif' => true,
            ]);
        }

        $filiere = Filiere::where('code', 'GL')->first();
        $filiere->update(['responsable_id' => $users['chef_filiere']->id]);
        $l3 = Niveau::where('filiere_id', $filiere->id)->where('code', 'L3')->first();
        $annee = AnneeAcademique::courante();

        // 2. Semestres et modules de L3
        $s5 = Semestre::firstOrCreate(['niveau_id' => $l3->id, 'code' => 'S5'], ['libelle' => 'Semestre 5']);
        $s6 = Semestre::firstOrCreate(['niveau_id' => $l3->id, 'code' => 'S6'], ['libelle' => 'Semestre 6']);

        $modules = [
            [$s5, 'INF-301', 'Algorithmique Avancée', 3, 6],
            [$s5, 'INF-302', 'Bases de Données Relationnelles', 3, 6],
            [$s5, 'INF-303', 'Développement Web Backend', 2, 5],
            [$s5, 'MAT-305', 'Probabilités et Statistiques', 2, 5],
            [$s5, 'ANG-301', 'Anglais Technique', 1, 3],
            [$s5, 'COM-301', 'Techniques de Communication', 1, 5],
            [$s6, 'INF-311', 'Réseaux et Systèmes', 3, 6],
            [$s6, 'INF-312', 'Génie Logiciel et UML', 3, 6],
            [$s6, 'INF-313', 'Programmation Mobile', 2, 6],
            [$s6, 'PRJ-310', 'Projet Tutoré', 3, 12],
        ];
        $mods = [];
        foreach ($modules as [$sem, $code, $intitule, $coef, $credits]) {
            $mods[$code] = Module::firstOrCreate(['code' => $code], [
                'intitule' => $intitule, 'filiere_id' => $filiere->id, 'semestre_id' => $sem->id,
                'responsable_id' => $users['enseignant']->id, 'coefficient' => $coef, 'credits' => $credits, 'statut' => 'actif',
            ]);
        }

        // 3. Étudiants de démonstration
        $etudiants = [
            ['2023-0492', 'Alioune', 'DIALLO', 'A'], ['2023-0105', 'Mariama', 'BA', 'A'],
            ['2023-0881', 'Cheikh', 'FALL', 'B'], ['2023-0112', 'Khady', 'SECK', 'B'],
            ['2023-0334', 'Ibrahima', 'GUEYE', 'A'], ['2023-0457', 'Aminata', 'NDOYE', 'B'],
            ['2023-0520', 'Ousmane', 'CISSE', 'A'], ['2023-0618', 'Ndeye', 'MBAYE', 'B'],
        ];
        $liste = [];
        foreach ($etudiants as [$mat, $prenom, $nom, $groupe]) {
            $liste[] = Etudiant::firstOrCreate(['matricule' => $mat], [
                'prenom' => $prenom, 'nom' => $nom, 'groupe' => 'Groupe '.$groupe,
                'email' => strtolower($prenom.'.'.$nom).'@etu.uahb.sn',
                'niveau_id' => $l3->id, 'annee_academique_id' => $annee->id,
            ]);
        }

        $inscriptions = [];
        foreach ($liste as $etudiant) {
            foreach ($mods as $module) {
                $inscriptions[] = [
                    'etudiant_id' => $etudiant->id,
                    'module_id' => $module->id,
                    'annee_academique_id' => $annee->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }
        DB::table('etudiant_module')->insertOrIgnore($inscriptions);

        // 4. Notes : S5 validées (bulletins imprimables), S6 en cours de validation
        mt_srand(2026);
        foreach ($liste as $i => $etudiant) {
            $niveauEtudiant = [15, 12, 16.5, 9, 13, 11, 7.5, 14][$i]; // profil de chaque étudiant
            foreach ($mods as $code => $module) {
                $estS5 = $module->semestre_id === $s5->id;
                if (! $estS5 && $code === 'PRJ-310') {
                    continue; // projet pas encore noté
                }
                $n = fn () => max(0, min(20, round(($niveauEtudiant + mt_rand(-30, 30) / 10) * 4) / 4));
                $devoir = $n();
                $tp = $n();
                $examen = $n();
                $statut = $estS5
                    ? (Note::calculerMoyenne($devoir, $tp, null, $examen) >= 10 ? 'valide' : 'soumis')
                    : ($i % 2 ? 'soumis' : 'brouillon');

                Note::firstOrCreate(
                    ['etudiant_id' => $etudiant->id, 'module_id' => $module->id, 'annee_academique_id' => $annee->id, 'session' => 'normale'],
                    [
                        'note_devoir' => $devoir, 'note_tp' => $tp, 'note_examen' => $examen,
                        'statut' => $statut,
                        'saisi_par' => $users['enseignant']->id,
                    ]
                );
            }
        }
    }
}
