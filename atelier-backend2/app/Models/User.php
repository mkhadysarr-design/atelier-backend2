<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'prenom', 'nom', 'email', 'telephone', 'role', 'departement_id',
        'password', 'actif', 'avatar', 'signature_path', 'signature_hash',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    public const ROLES = [
        'administrateur' => 'Administrateur',
        'scolarite' => 'Scolarité',
        'chef_filiere' => 'Chef de filière',
        'enseignant' => 'Enseignant',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'derniere_connexion' => 'datetime',
            'password' => 'hashed',
            'actif' => 'boolean',
            'two_factor_active' => 'boolean',
        ];
    }

    public function autorisations(): array
    {
        return match ($this->role) {
            'administrateur' => [
                'description' => 'Accès complet à la configuration académique, aux comptes utilisateurs, aux archives et au journal d’audit.',
                'permissions' => [
                    'Gérer les comptes utilisateurs et rôles',
                    'Configurer départements, filières et modules',
                    'Gérer les dossiers étudiants',
                    'Consulter les journaux d’audit et exports',
                ],
            ],
            'scolarite' => [
                'description' => 'Contrôle global des inscriptions, saisie d’appui, validation des notes et génération des documents officiels.',
                'permissions' => [
                    'Gérer les étudiants et inscriptions',
                    'Valider, rejeter et verrouiller les notes',
                    'Déposer des scans et saisir des notes',
                    'Générer bulletins, PV de délibération et CSV',
                ],
            ],
            'chef_filiere' => [
                'description' => 'Supervision pédagogique des filières rattachées, validation des notes et édition des procès-verbaux.',
                'permissions' => [
                    'Gérer les niveaux, semestres et modules de sa filière',
                    'Consulter et valider les notes de sa filière',
                    'Consulter les feuilles numérisées de sa filière',
                    'Exporter bulletins, PV et listes de sa filière',
                ],
            ],
            default => [
                'description' => 'Dépôt des feuilles de notes numérisées, saisie/rectification et suivi de validation de ses modules.',
                'permissions' => [
                    'Importer et chiffrer les scans de ses modules',
                    'Saisir et modifier les brouillons de notes',
                    'Soumettre les notes à validation',
                    'Suivre le statut de validation et les alertes',
                ],
            ],
        };
    }

    public function getNomCompletAttribute(): string
    {
        return $this->prenom.' '.$this->nom;
    }

    public function getLibelleRoleAttribute(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    public function aRole(string ...$roles): bool
    {
        return in_array($this->role, $roles);
    }

    public function departement()
    {
        return $this->belongsTo(Departement::class);
    }
}
