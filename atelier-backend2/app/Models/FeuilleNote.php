<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeuilleNote extends Model
{
    protected $table = 'feuilles_notes';

    protected $fillable = [
        'module_id', 'annee_academique_id', 'enseignant_id', 'session', 'date_examen',
        'nom_fichier', 'chemin_fichier', 'type_fichier', 'taille', 'source', 'chiffre',
        'statut_ocr', 'texte_ocr', 'donnees_ocr', 'message_erreur', 'statut',
    ];

    protected $casts = [
        'date_examen' => 'date',
        'donnees_ocr' => 'array',
    ];

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function enseignant()
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }

    public static function synchroniserStatut(?int $feuilleId): void
    {
        if (! $feuilleId) {
            return;
        }

        $statuts = Note::where('feuille_note_id', $feuilleId)->pluck('statut');
        if ($statuts->isEmpty()) {
            return;
        }

        $statut = match (true) {
            $statuts->every(fn (string $s) => $s === 'verrouille') => 'verrouille',
            $statuts->every(fn (string $s) => in_array($s, ['valide', 'verrouille'], true)) => 'valide',
            $statuts->contains('soumis') => 'soumis',
            default => 'brouillon',
        };

        static::whereKey($feuilleId)->update(['statut' => $statut]);
    }
}
