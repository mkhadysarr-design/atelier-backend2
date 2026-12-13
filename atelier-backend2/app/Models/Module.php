<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Module extends Model
{
    protected $fillable = ['code', 'intitule', 'filiere_id', 'semestre_id', 'responsable_id', 'coefficient', 'credits', 'statut', 'cloture'];

    protected $casts = ['cloture' => 'boolean', 'coefficient' => 'float'];

    public const STATUTS = ['actif' => 'Actif', 'en_attente' => 'En attente', 'archive' => 'Archivé'];

    public function filiere()
    {
        return $this->belongsTo(Filiere::class);
    }

    public function semestre()
    {
        return $this->belongsTo(Semestre::class);
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function feuillesNotes()
    {
        return $this->hasMany(FeuilleNote::class);
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    // Les étudiants du module = les étudiants du niveau du semestre
    public function etudiants()
    {
        return Etudiant::where('niveau_id', $this->semestre->niveau_id)->orderBy('nom')->orderBy('prenom');
    }
}
