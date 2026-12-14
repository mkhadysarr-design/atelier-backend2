<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $inscriptions = DB::table('etudiants')
            ->join('semestres', 'semestres.niveau_id', '=', 'etudiants.niveau_id')
            ->join('modules', 'modules.semestre_id', '=', 'semestres.id')
            ->select('etudiants.id as etudiant_id', 'modules.id as module_id', 'etudiants.annee_academique_id')
            ->get()
            ->map(fn ($row) => [
                'etudiant_id' => $row->etudiant_id,
                'module_id' => $row->module_id,
                'annee_academique_id' => $row->annee_academique_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach ($inscriptions->chunk(500) as $lot) {
            DB::table('etudiant_module')->insertOrIgnore($lot->all());
        }
    }

    public function down(): void
    {
        // Keep module enrollments when rolling back; they may have been edited after migration.
    }
};
