<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('notes')
            ->where('session', 'normale')
            ->whereIn('statut', ['valide', 'verrouille'])
            ->where(fn ($query) => $query->whereNull('moyenne')->orWhere('moyenne', '<', 10))
            ->update(['statut' => 'soumis', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Previous statuses cannot be restored safely after this data correction.
    }
};
