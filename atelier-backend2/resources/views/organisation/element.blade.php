@extends('layouts.app')
@php
    $titres = [
        'departement' => 'département',
        'filiere' => 'filière',
        'niveau' => 'niveau',
        'semestre' => 'semestre',
    ];
@endphp
@section('titre', 'Modifier un '.$titres[$type])
@section('contenu')
<div class="max-w-3xl w-full mx-auto flex flex-col gap-6">
    <div>
        <a href="{{ route('organisation.index') }}" class="text-sm text-[#4c669a] hover:text-primary flex items-center gap-1">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span> Retour à l'organisation
        </a>
        <h1 class="text-3xl font-bold tracking-tight mt-2">Modifier le {{ $titres[$type] }}</h1>
    </div>

    <form method="POST" action="{{ route('organisation.elements.update', [$type, $element->id]) }}" class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        @csrf
        @method('PUT')

        @if($type === 'departement')
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Code *</span><input name="code" value="{{ old('code', $element->code) }}" required maxlength="20" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Nom *</span><input name="nom" value="{{ old('nom', $element->nom) }}" required maxlength="150" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Responsable</span>
                <select name="chef_id" class="champ"><option value="">Aucun</option>@foreach($utilisateurs as $user)<option value="{{ $user->id }}" @selected(old('chef_id', $element->chef_id) == $user->id)>{{ $user->nom_complet }}</option>@endforeach</select>
            </label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Description</span><textarea name="description" rows="4" class="champ">{{ old('description', $element->description) }}</textarea></label>
        @elseif($type === 'filiere')
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Département *</span>
                <select name="departement_id" required class="champ"><option value="">Choisir un département</option>@foreach($departements as $departement)<option value="{{ $departement->id }}" @selected(old('departement_id', $element->departement_id) == $departement->id)>{{ $departement->nom }}</option>@endforeach</select>
            </label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Code *</span><input name="code" value="{{ old('code', $element->code) }}" required maxlength="20" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Nom *</span><input name="nom" value="{{ old('nom', $element->nom) }}" required maxlength="150" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Responsable</span>
                <select name="responsable_id" class="champ"><option value="">Aucun</option>@foreach($chefsFiliere as $user)<option value="{{ $user->id }}" @selected(old('responsable_id', $element->responsable_id) == $user->id)>{{ $user->nom_complet }}</option>@endforeach</select>
            </label>
        @elseif($type === 'niveau')
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Filière *</span>
                <select name="filiere_id" required class="champ"><option value="">Choisir une filière</option>@foreach($filieres as $filiere)<option value="{{ $filiere->id }}" @selected(old('filiere_id', $element->filiere_id) == $filiere->id)>{{ $filiere->nom }}</option>@endforeach</select>
            </label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Code *</span><input name="code" value="{{ old('code', $element->code) }}" required maxlength="10" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Libellé *</span><input name="libelle" value="{{ old('libelle', $element->libelle) }}" required maxlength="150" class="champ"/></label>
        @else
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Niveau *</span>
                <select name="niveau_id" required class="champ"><option value="">Choisir un niveau</option>@foreach($niveaux as $niveau)<option value="{{ $niveau->id }}" @selected(old('niveau_id', $element->niveau_id) == $niveau->id)>{{ $niveau->libelle }}</option>@endforeach</select>
            </label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Code *</span><input name="code" value="{{ old('code', $element->code) }}" required maxlength="10" class="champ"/></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Libellé *</span><input name="libelle" value="{{ old('libelle', $element->libelle) }}" required maxlength="100" class="champ"/></label>
        @endif

        <div class="flex justify-end gap-3 border-t border-[#e7ebf3] pt-4">
            <a href="{{ route('organisation.index') }}" class="h-10 px-5 flex items-center rounded-lg border border-[#cfd7e7] text-sm">Annuler</a>
            <button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Enregistrer</button>
        </div>
    </form>
</div>
@endsection
