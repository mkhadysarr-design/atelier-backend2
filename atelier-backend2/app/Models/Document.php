<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $fillable = [
        'documentable_type',
        'documentable_id',
        'titre',
        'type',
        'chemin_fichier',
        'chiffre',
        'ajoute_par',
    ];

    protected $casts = [
        'chiffre' => 'boolean',
    ];

    public const TYPES = [
        'programme' => 'Programme',
        'reglement' => 'Règlement',
        'bareme' => 'Barème',
        'autre' => 'Autre',
    ];

    public function documentable()
    {
        return $this->morphTo();
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'ajoute_par');
    }
}
