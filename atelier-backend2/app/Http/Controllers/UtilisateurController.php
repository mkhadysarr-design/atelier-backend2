<?php

namespace App\Http\Controllers;

use App\Models\Departement;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// Gestion des comptes (réservée à l'administrateur)
class UtilisateurController extends Controller
{
    public function index()
    {
        return view('utilisateurs.index', [
            'utilisateurs' => User::with('departement')->orderBy('nom')->get(),
            'departements' => Departement::orderBy('nom')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $donnees = $request->validate([
            'prenom' => 'required|string|max:100',
            'nom' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email',
            'telephone' => 'nullable|string|max:30',
            'role' => 'required|in:'.implode(',', array_keys(User::ROLES)),
            'departement_id' => 'nullable|exists:departements,id',
            'password' => ['required', Password::min(8)],
        ]);
        $user = User::create($donnees);
        Audit::log('creation', $user, null, $user->only(['prenom', 'nom', 'email', 'role']));

        return back()->with('success', "Le compte de {$user->nom_complet} a été créé.");
    }

    public function edit(User $utilisateur)
    {
        return view('utilisateurs.edit', [
            'utilisateur' => $utilisateur,
            'departements' => Departement::orderBy('nom')->get(),
        ]);
    }

    public function update(Request $request, User $utilisateur)
    {
        $donnees = $request->validate([
            'prenom' => 'required|string|max:100',
            'nom' => 'required|string|max:100',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($utilisateur->id)],
            'telephone' => 'nullable|string|max:30',
            'role' => 'required|in:'.implode(',', array_keys(User::ROLES)),
            'departement_id' => 'nullable|exists:departements,id',
            'password' => ['nullable', Password::min(8)],
        ]);

        if ($utilisateur->is(auth()->user()) && $donnees['role'] !== 'administrateur') {
            return back()->withErrors(['role' => 'Vous ne pouvez pas retirer votre propre rôle administrateur.'])->withInput();
        }

        if (blank($donnees['password'] ?? null)) {
            unset($donnees['password']);
        }

        $avant = $utilisateur->only(['prenom', 'nom', 'email', 'telephone', 'role', 'departement_id']);
        $utilisateur->update($donnees);
        Audit::log('modification_compte', $utilisateur, $avant, $utilisateur->only(array_keys($avant)));

        return redirect()->route('utilisateurs.index')
            ->with('success', "Le compte de {$utilisateur->nom_complet} a été modifié.");
    }

    public function basculer(User $utilisateur)
    {
        if ($utilisateur->id === auth()->id()) {
            return back()->with('erreur', 'Vous ne pouvez pas désactiver votre propre compte.');
        }
        $utilisateur->update(['actif' => ! $utilisateur->actif]);
        Audit::log($utilisateur->actif ? 'activation_compte' : 'desactivation_compte', $utilisateur);

        return back()->with('success', "Le compte de {$utilisateur->nom_complet} a été ".($utilisateur->actif ? 'activé.' : 'désactivé.'));
    }
}
