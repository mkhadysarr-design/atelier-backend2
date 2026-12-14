@extends('layouts.app')
@section('titre', 'Paramètres')
@section('contenu')
@php $u = auth()->user(); @endphp
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold tracking-tight">Profil, Sécurité &amp; Conformité</h1>
        <p class="text-[#4c669a] mt-1">Gérez vos informations personnelles, votre signature, le 2FA, vos sessions et vos droits RGPD.</p>
    </div>
    <a href="{{ route('parametres.rgpd') }}" class="h-10 px-4 rounded-lg border border-[#cfd7e7] bg-white text-sm font-medium inline-flex items-center gap-2 hover:border-primary">
        <span class="material-symbols-outlined text-[18px]">download</span> Exporter mes données (RGPD)
    </a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col items-center text-center gap-3">
        @if($u->avatar)
            <img src="{{ route('parametres.avatar.show', $u) }}" alt="Avatar" class="size-24 rounded-full object-cover border border-[#e7ebf3]"/>
        @else
            <div class="size-24 rounded-full bg-primary/10 text-primary font-bold text-2xl flex items-center justify-center">{{ mb_strtoupper(mb_substr($u->prenom, 0, 1).mb_substr($u->nom, 0, 1)) }}</div>
        @endif
        <div>
            <p class="font-bold text-lg">{{ $u->nom_complet }}</p>
            <p class="text-sm text-[#4c669a]">{{ $u->email }}</p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs bg-primary/10 text-primary flex items-center gap-1"><span class="material-symbols-outlined text-[16px]">verified_user</span>{{ $u->libelle_role }}</span>
        <p class="text-xs text-[#4c669a]">Dernière connexion : {{ $u->derniere_connexion?->format('d/m/Y à H:i') ?? '—' }}</p>

        <form method="POST" action="{{ route('parametres.avatar') }}" enctype="multipart/form-data" class="w-full pt-3 border-t border-[#e7ebf3] flex flex-col gap-2">
            @csrf
            <input type="file" name="avatar" accept="image/*" required class="text-xs"/>
            <button class="h-9 rounded-lg bg-[#f0f2f5] hover:bg-gray-200 text-xs font-bold">Changer l'avatar</button>
        </form>
    </div>

    <form method="POST" action="{{ route('parametres.update') }}" class="lg:col-span-2 bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        @csrf @method('PUT')
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">person</span> Informations Personnelles</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Prénom</span><input name="prenom" value="{{ old('prenom', $u->prenom) }}" required class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Nom</span><input name="nom" value="{{ old('nom', $u->nom) }}" required class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Adresse Email</span><input type="email" name="email" value="{{ old('email', $u->email) }}" required class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Téléphone</span><input name="telephone" value="{{ old('telephone', $u->telephone) }}" class="champ"/></label>
            <label class="flex flex-col gap-1 md:col-span-2"><span class="text-sm font-medium">Département académique</span>
                <select name="departement_id" class="champ"><option value="">—</option>@foreach($departements as $d)<option value="{{ $d->id }}" @selected(old('departement_id', $u->departement_id) == $d->id)>{{ $d->nom }}</option>@endforeach</select></label>
        </div>
        <div><button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Sauvegarder</button></div>
    </form>
</div>

{{-- Rôles & Autorisations + Spécimen de signature --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">shield_person</span> Rôle et Autorisations</h3>
        <p class="text-sm text-[#4c669a] p-3 rounded-lg bg-blue-50 border border-blue-100">{{ $autorisations['description'] }}</p>
        <ul class="grid grid-cols-1 gap-2 text-sm">
            @foreach($autorisations['permissions'] as $perm)
                <li class="flex items-center gap-2"><span class="material-symbols-outlined text-green-600 text-[18px]">check_circle</span>{{ $perm }}</li>
            @endforeach
        </ul>
    </div>

    <div class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">draw</span> Signature numérique / biométrique (Option avancée)</h3>
        <p class="text-xs text-[#4c669a]">Enregistrez votre spécimen de signature (chiffré au repos avec empreinte SHA-256) pour signer automatiquement vos validations de feuilles et PV.</p>
        @if($u->signature_path)
            <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e7ebf3] flex items-center justify-between gap-3">
                <img src="{{ route('parametres.signature.show', $u) }}" alt="Signature" class="h-14 object-contain bg-white px-2 rounded border border-[#e7ebf3]"/>
                <span class="text-xs font-mono text-green-700">SHA-256 : {{ substr((string) $u->signature_hash, 0, 16) }}…</span>
            </div>
        @endif
        <form method="POST" action="{{ route('parametres.signature') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
            @csrf
            <input type="file" name="signature" accept="image/png,image/jpeg,image/webp" required class="text-xs flex-1"/>
            <button class="h-10 px-4 rounded-lg bg-primary text-white text-sm font-bold">Enregistrer signature</button>
        </form>
    </div>
</div>

{{-- Sécurité : Mot de passe, 2FA, Sessions actives --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <form method="POST" action="{{ route('parametres.password') }}" class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        @csrf @method('PUT')
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">lock_reset</span> Changer le mot de passe</h3>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Mot de passe actuel</span><input type="password" name="actuel" required class="champ"/></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Nouveau mot de passe</span><input type="password" name="password" required class="champ"/></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Confirmer</span><input type="password" name="password_confirmation" required class="champ"/></label>
        <div><button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Mettre à jour</button></div>
    </form>

    <div class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-6">
        <form method="POST" action="{{ route('parametres.2fa') }}" class="flex flex-col gap-3">
            @csrf @method('PUT')
            <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">phonelink_lock</span> Authentification à deux facteurs (2FA)</h3>
            <label class="flex items-center justify-between p-3 rounded-lg bg-[#f8f9fc] border border-[#e7ebf3] cursor-pointer">
                <span class="text-sm font-medium">Activer la vérification en deux étapes</span>
                <input type="checkbox" name="two_factor_active" value="1" @checked($u->two_factor_active) class="rounded border-[#cfd7e7] text-primary"/>
            </label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Canal 2FA</span>
                <select name="two_factor_methode" class="champ">
                    <option value="email" @selected(($u->two_factor_methode ?? 'email') === 'email')>Email</option>
                    <option value="sms" @selected($u->two_factor_methode === 'sms')>SMS</option>
                    <option value="application" @selected($u->two_factor_methode === 'application')>Application d'authentification</option>
                </select></label>
            <div><button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Enregistrer le 2FA</button></div>
        </form>

        <div class="pt-4 border-t border-[#e7ebf3] flex flex-col gap-3">
            <h3 class="font-bold text-sm">Sessions actives ({{ $sessions->count() }})</h3>
            <ul class="divide-y divide-[#e7ebf3] text-xs max-h-36 overflow-y-auto">
                @foreach($sessions as $s)
                    <li class="py-2 flex items-center justify-between gap-2">
                        <span class="truncate">{{ $s->ip_address ?? 'IP inconnue' }} · {{ \Illuminate\Support\Str::limit($s->user_agent ?? 'Navigateur', 40) }}</span>
                        @if($s->id === $sessionActuelle)
                            <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700 font-bold shrink-0">Actuelle</span>
                        @else
                            <span class="text-[#4c669a] shrink-0">{{ \Carbon\Carbon::createFromTimestamp($s->last_activity)->diffForHumans() }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('parametres.sessions') }}">
                @csrf @method('DELETE')
                <button class="w-full h-10 rounded-lg border border-red-200 bg-red-50 text-red-700 text-sm font-bold hover:bg-red-100">Déconnecter les autres sessions</button>
            </form>
        </div>
    </div>
</div>
@endsection
