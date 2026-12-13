<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnneeAcademique extends Model
{
    protected $table = 'annees_academiques';

    protected $fillable = ['libelle', 'date_debut', 'date_fin', 'en_cours'];

    public static function courante(): ?self
    {
        return static::where('en_cours', true)->first() ?? static::orderByDesc('libelle')->first();
    }
}
