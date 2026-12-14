<?php

namespace App\Http\Controllers;

use App\Models\Departement;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// Profil de l'utilisateur connecté
class ParametresController extends Controller
{
    public function edit()
    {
        $user = auth()->user();

        return view('parametres.index', [
            'departements' => Departement::orderBy('nom')->get(),
            'autorisations' => $user->autorisations(),
            'sessions' => DB::table('sessions')
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->get(),
            'sessionActuelle' => session()->getId(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $donnees = $request->validate([
            'prenom' => 'required|string|max:100',
            'nom' => 'required|string|max:100',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user)],
            'telephone' => 'nullable|string|max:30',
            'departement_id' => 'nullable|exists:departements,id',
        ]);
        $avant = $user->only(array_keys($donnees));
        $user->update($donnees);
        Audit::log('modification_profil', $user, $avant, $donnees);

        return back()->with('success', 'Votre profil a été mis à jour.');
    }

    public function motDePasse(Request $request)
    {
        $request->validate([
            'actuel' => 'required',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($request->actuel, $request->user()->password)) {
            return back()->withErrors(['actuel' => 'Le mot de passe actuel est incorrect.']);
        }

        $request->user()->update(['password' => $request->password]);
        Audit::log('changement_mot_de_passe', $request->user());

        return back()->with('success', 'Votre mot de passe a été changé.');
    }

    public function avatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $user = $request->user();
        if ($user->avatar && Storage::disk('local')->exists($user->avatar)) {
            Storage::disk('local')->delete($user->avatar);
        }

        $chemin = $request->file('avatar')->store("avatars/{$user->id}", 'local');
        $user->update(['avatar' => $chemin]);
        Audit::log('modification_avatar', $user);

        return back()->with('success', 'Votre avatar a été mis à jour.');
    }

    public function afficherAvatar(User $utilisateur)
    {
        abort_unless($utilisateur->avatar && Storage::disk('local')->exists($utilisateur->avatar), 404);

        return Storage::disk('local')->response($utilisateur->avatar);
    }

    public function twoFactor(Request $request)
    {
        $donnees = $request->validate([
            'two_factor_active' => 'nullable|boolean',
            'two_factor_methode' => 'nullable|in:email,sms,application',
        ]);

        $user = $request->user();
        $active = $request->boolean('two_factor_active');
        $methode = $active ? ($donnees['two_factor_methode'] ?? $user->two_factor_methode ?? 'email') : null;

        $avant = $user->only(['two_factor_active', 'two_factor_methode']);
        $user->forceFill([
            'two_factor_active' => $active,
            'two_factor_methode' => $methode,
        ])->save();

        Audit::log('configuration_2fa', $user, $avant, $user->only(['two_factor_active', 'two_factor_methode']));

        return back()->with('success', $active
            ? 'Authentification à deux facteurs (2FA) activée via '.strtoupper($methode).'.'
            : 'Authentification à deux facteurs (2FA) désactivée.');
    }

    public function deconnecterSessions(Request $request)
    {
        $user = $request->user();
        $supprimees = DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', session()->getId())
            ->delete();

        Audit::log('deconnexion_autres_sessions', $user, null, ['sessions_fermees' => $supprimees]);

        return back()->with('success', $supprimees > 0
            ? "{$supprimees} autre(s) session(s) ont été déconnectée(s)."
            : 'Aucune autre session active trouvée.');
    }

    // Dépôt du spécimen de signature (chiffré au repos + empreinte SHA-256)
    public function signature(Request $request)
    {
        $request->validate([
            'signature' => 'required|image|mimes:png,jpg,jpeg,webp|max:1024',
        ]);

        $user = $request->user();
        if ($user->signature_path && Storage::disk('local')->exists($user->signature_path)) {
            Storage::disk('local')->delete($user->signature_path);
        }

        $contenu = $request->file('signature')->get();
        $hash = hash('sha256', $contenu);
        $chemin = "signatures/{$user->id}.enc";
        Storage::disk('local')->put($chemin, Crypt::encrypt($contenu));

        $user->update([
            'signature_path' => $chemin,
            'signature_hash' => $hash,
        ]);
        Audit::log('enregistrement_signature', $user, null, ['empreinte' => $hash]);

        return back()->with('success', 'Spécimen de signature enregistré et chiffré (empreinte : '.substr($hash, 0, 12).'…).');
    }

    public function afficherSignature(User $utilisateur)
    {
        abort_unless(
            $utilisateur->id === auth()->id() || auth()->user()->aRole('administrateur', 'scolarite'),
            403
        );
        abort_unless($utilisateur->signature_path && Storage::disk('local')->exists($utilisateur->signature_path), 404);

        $contenu = Storage::disk('local')->get($utilisateur->signature_path);
        try {
            $contenu = Crypt::decrypt($contenu);
        } catch (DecryptException) {
            // fallback
        }

        return response($contenu, 200, ['Content-Type' => 'image/png']);
    }

    // Conformité RGPD : export de portabilité des données personnelles de l'utilisateur
    public function exporterDonneesRgpd(Request $request)
    {
        $user = $request->user()->load('departement');
        $activites = DB::table('journal_audit')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $payload = [
            'export_rgpd' => [
                'genere_le' => now()->toIso8601String(),
                'base_legale' => 'Droit d’accès et de portabilité (RGPD)',
            ],
            'utilisateur' => [
                'id' => $user->id,
                'prenom' => $user->prenom,
                'nom' => $user->nom,
                'email' => $user->email,
                'telephone' => $user->telephone,
                'role' => $user->role,
                'departement' => $user->departement?->nom,
                'two_factor_active' => $user->two_factor_active,
                'two_factor_methode' => $user->two_factor_methode,
                'signature_empreinte' => $user->signature_hash,
                'derniere_connexion' => $user->derniere_connexion?->toIso8601String(),
            ],
            'historique_activites' => $activites,
        ];

        Audit::log('export_donnees_rgpd', $user);

        return response(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mes_donnees_rgpd_'.$user->id.'.json"',
        ]);
    }
}
