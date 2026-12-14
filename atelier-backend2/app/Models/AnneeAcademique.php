<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnneeAcademique extends Model
{
    protected $table = 'annees_academiques';

    protected $fillable = ['libelle', 'date_debut', 'date_fin', 'en_cours', 'archivee'];

    protected $casts = [
        'date_debut' => 'date',
        'date_fin' => 'date',
        'en_cours' => 'boolean',
        'archivee' => 'boolean',
    ];

    public static function courante(): ?self
    {
        return static::where('en_cours', true)->first() ?? static::orderByDesc('libelle')->first();
    }
}
