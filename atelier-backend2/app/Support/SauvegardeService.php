<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Sauvegarde automatique et chiffrée de la plateforme + politique de rétention.
 */
class SauvegardeService
{
    public const TABLES_SAUVEGARDE = [
        'annees_academiques',
        'departements',
        'filieres',
        'niveaux',
        'semestres',
        'modules',
        'etudiants',
        'feuilles_notes',
        'notes',
        'validations',
        'documents',
        'exports',
        'journal_audit',
    ];

    public static function retentionJours(): int
    {
        $val = DB::table('parametres_systeme')->where('cle', 'retention_sauvegardes_jours')->value('valeur');

        return max(7, min(3650, (int) ($val ?: 90)));
    }

    public static function creerSauvegarde(string $type = 'manuelle', ?int $userId = null, ?int $retentionJours = null): object
    {
        $jours = $retentionJours ?? self::retentionJours();
        $horodatage = now()->format('Ymd_His');
        $nom = "backup_edusecure_{$horodatage}.json.enc";
        $chemin = "sauvegardes/{$nom}";

        $donnees = [
            'genere_le' => now()->toIso8601String(),
            'version' => '1.0',
            'retention_jours' => $jours,
            'tables' => [],
        ];

        foreach (self::TABLES_SAUVEGARDE as $table) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                $donnees['tables'][$table] = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
            }
        }

        $json = json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $empreinte = hash('sha256', $json);
        $chiffre = Crypt::encrypt($json);

        Storage::disk('local')->put($chemin, $chiffre);

        $id = DB::table('sauvegardes')->insertGetId([
            'nom_fichier' => $nom,
            'chemin_fichier' => $chemin,
            'taille' => strlen($chiffre),
            'chiffre' => true,
            'type' => $type,
            'statut' => 'reussie',
            'empreinte_sha256' => $empreinte,
            'retention_jusqu_a' => now()->addDays($jours),
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Audit::log('sauvegarde_'.$type, null, null, ['fichier' => $nom, 'empreinte' => $empreinte, 'retention_jours' => $jours]);
        self::appliquerRetention();

        return DB::table('sauvegardes')->where('id', $id)->first();
    }

    public static function appliquerRetention(): int
    {
        $expirees = DB::table('sauvegardes')
            ->whereNotNull('retention_jusqu_a')
            ->where('retention_jusqu_a', '<', now())
            ->get();

        $supprimees = 0;
        foreach ($expirees as $s) {
            if (Storage::disk('local')->exists($s->chemin_fichier)) {
                Storage::disk('local')->delete($s->chemin_fichier);
            }
            DB::table('sauvegardes')->where('id', $s->id)->delete();
            $supprimees++;
        }

        if ($supprimees > 0) {
            Audit::log('purge_retention_sauvegardes', null, null, ['supprimees' => $supprimees]);
        }

        return $supprimees;
    }

    public static function dechiffrer(object $sauvegarde): ?string
    {
        if (! Storage::disk('local')->exists($sauvegarde->chemin_fichier)) {
            return null;
        }

        $contenu = Storage::disk('local')->get($sauvegarde->chemin_fichier);

        return $sauvegarde->chiffre ? Crypt::decrypt($contenu) : $contenu;
    }
}
