@extends('layouts.app')
@section('titre', 'Modifier un compte')
@section('contenu')
<div class="max-w-3xl w-full mx-auto flex flex-col gap-6">
    <div>
        <a href="{{ route('utilisateurs.index') }}" class="text-sm text-[#4c669a] hover:text-primary flex items-center gap-1">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span> Retour aux comptes
        </a>
        <h1 class="text-3xl font-bold tracking-tight mt-2">Modifier {{ $utilisateur->nom_complet }}</h1>
    </div>

    <form method="POST" action="{{ route('utilisateurs.update', $utilisateur) }}" class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Prénom *</span><input name="prenom" value="{{ old('prenom', $utilisateur->prenom) }}" required maxlength="100" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Nom *</span><input name="nom" value="{{ old('nom', $utilisateur->nom) }}" required maxlength="100" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Email *</span><input type="email" name="email" value="{{ old('email', $utilisateur->email) }}" required class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Téléphone</span><input name="telephone" value="{{ old('telephone', $utilisateur->telephone) }}" maxlength="30" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Rôle *</span>
                <select name="role" required class="champ">@foreach(\App\Models\User::ROLES as $role => $libelle)<option value="{{ $role }}" @selected(old('role', $utilisateur->role) === $role)>{{ $libelle }}</option>@endforeach</select>
            </label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Département</span>
                <select name="departement_id" class="champ"><option value="">Aucun</option>@foreach($departements as $departement)<option value="{{ $departement->id }}" @selected(old('departement_id', $utilisateur->departement_id) == $departement->id)>{{ $departement->nom }}</option>@endforeach</select>
            </label>
        </div>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Nouveau mot de passe</span><input type="password" name="password" minlength="8" autocomplete="new-password" class="champ"/><span class="text-xs text-[#4c669a]">Laisser vide pour conserver le mot de passe actuel.</span></label>
        <div class="flex justify-end gap-3 border-t border-[#e7ebf3] pt-4">
            <a href="{{ route('utilisateurs.index') }}" class="h-10 px-5 flex items-center rounded-lg border border-[#cfd7e7] text-sm">Annuler</a>
            <button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Enregistrer</button>
        </div>
    </form>
</div>
@endsection
