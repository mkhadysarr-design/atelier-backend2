<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AuthController extends Controller
{
    public function formulaire()
    {
        return view('auth.login');
    }

    public function connexion(Request $request)
    {
        $identifiants = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (! Auth::attempt($identifiants + ['actif' => true], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email ou mot de passe incorrect.'])->onlyInput('email');
        }

        $user = $request->user();
        if ($user->two_factor_active) {
            Auth::logout();
            $code = (string) random_int(100000, 999999);
            $request->session()->put([
                '2fa_user_id' => $user->id,
                '2fa_remember' => $request->boolean('remember'),
                '2fa_code' => $code,
                '2fa_expires_at' => now()->addMinutes(10)->timestamp,
            ]);
            Log::info("Code 2FA EduSecure pour {$user->email} ({$user->two_factor_methode}) : {$code}");
            if ($user->two_factor_methode === 'email') {
                try {
                    Mail::raw("Votre code de vérification EduSecure est : {$code} (valable 10 minutes).", function ($message) use ($user) {
                        $message->to($user->email)->subject('EduSecure — Code de vérification 2FA');
                    });
                } catch (Throwable $e) {
                    Log::warning('Envoi email 2FA non abouti : '.$e->getMessage());
                }
            }

            return redirect()->route('login.2fa');
        }

        $request->session()->regenerate();
        $user->forceFill(['derniere_connexion' => now()])->save();
        Audit::log('connexion', $user);

        return redirect()->intended(route('dashboard'));
    }

    public function formulaire2fa(Request $request)
    {
        if (! $request->session()->has('2fa_user_id')) {
            return redirect()->route('login');
        }

        $user = User::find($request->session()->get('2fa_user_id'));
        if (! $user || ! $user->actif) {
            $request->session()->forget(['2fa_user_id', '2fa_remember', '2fa_code', '2fa_expires_at']);

            return redirect()->route('login');
        }

        return view('auth.two_factor', [
            'methode' => $user->two_factor_methode ?? 'email',
            'email' => $user->email,
            'codeLocal' => app()->environment('local') ? $request->session()->get('2fa_code') : null,
        ]);
    }

    public function verifier2fa(Request $request)
    {
        $request->validate(['code' => 'required|digits:6']);

        $userId = $request->session()->get('2fa_user_id');
        $codeAttendu = $request->session()->get('2fa_code');
        $expireLe = (int) $request->session()->get('2fa_expires_at', 0);

        if (! $userId || ! $codeAttendu || now()->timestamp > $expireLe) {
            $request->session()->forget(['2fa_user_id', '2fa_remember', '2fa_code', '2fa_expires_at']);

            return redirect()->route('login')->withErrors(['email' => 'Le code de vérification a expiré. Veuillez vous reconnecter.']);
        }

        if (! hash_equals((string) $codeAttendu, (string) $request->code)) {
            return back()->withErrors(['code' => 'Code de vérification invalide.']);
        }

        $remember = (bool) $request->session()->get('2fa_remember', false);
        $request->session()->forget(['2fa_user_id', '2fa_remember', '2fa_code', '2fa_expires_at']);

        $user = User::whereKey($userId)->where('actif', true)->first();
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'Compte introuvable ou désactivé.']);
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['derniere_connexion' => now()])->save();
        Audit::log('connexion_2fa', $user);

        return redirect()->intended(route('dashboard'));
    }

    public function deconnexion(Request $request)
    {
        if ($request->user()) {
            Audit::log('deconnexion', $request->user());
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
