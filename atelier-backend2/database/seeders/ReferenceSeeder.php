<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Données minimales pour pouvoir choisir un niveau et une année dans le formulaire
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('annees_academiques')->updateOrInsert(
            ['libelle' => '2025-2026'],
            ['date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'en_cours' => true, 'created_at' => $now, 'updated_at' => $now]
        );

        DB::table('departements')->updateOrInsert(
            ['code' => 'INFO'],
            ['nom' => 'Informatique', 'created_at' => $now, 'updated_at' => $now]
        );
        $departementId = DB::table('departements')->where('code', 'INFO')->value('id');

        DB::table('filieres')->updateOrInsert(
            ['code' => 'GL'],
            ['departement_id' => $departementId, 'nom' => 'Génie Logiciel', 'created_at' => $now, 'updated_at' => $now]
        );
        $filiereId = DB::table('filieres')->where('code', 'GL')->value('id');

        foreach (['L1' => 'Licence 1', 'L2' => 'Licence 2', 'L3' => 'Licence 3'] as $code => $libelle) {
            DB::table('niveaux')->updateOrInsert(
                ['filiere_id' => $filiereId, 'code' => $code],
                ['libelle' => "$libelle - Génie Logiciel", 'created_at' => $now, 'updated_at' => $now]
            );
        }
    }
}
