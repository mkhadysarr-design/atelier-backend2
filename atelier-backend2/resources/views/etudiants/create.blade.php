@extends('layouts.app')
@section('titre', 'Gestion des Étudiants')
@section('contenu')
@php $edition = $etudiant->exists; @endphp
@php $modulesSelectionnes = array_map('intval', old('module_ids', $modulesInscrits)); @endphp
<div class="max-w-4xl w-full mx-auto flex flex-col gap-6">
    <div>
        <div class="flex items-center gap-2 text-sm text-[#4c669a] mb-2">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-1 hover:text-primary"><span class="material-symbols-outlined text-[18px]">home</span>Accueil</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <a href="{{ route('etudiants.index') }}" class="hover:text-primary">Étudiants</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <span class="text-[#0d121b] font-medium">{{ $edition ? 'Modifier' : 'Nouvel étudiant' }}</span>
        </div>
        <h1 class="text-3xl font-bold tracking-tight">{{ $edition ? 'Modifier un étudiant' : 'Ajouter un étudiant' }}</h1>
        <p class="text-[#4c669a] mt-1">Renseignez les informations de l'étudiant et son inscription.</p>
    </div>

    <form method="POST" action="{{ $edition ? route('etudiants.update', $etudiant) : route('etudiants.store') }}" class="bg-white rounded-xl border border-[#e7ebf3] shadow-sm">
        @csrf
        @if($edition) @method('PUT') @endif
        <div class="flex items-center gap-2 px-6 py-4 border-b border-[#e7ebf3]">
            <span class="material-symbols-outlined text-primary">person</span>
            <h3 class="font-bold">Informations Personnelles</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 p-6">
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Matricule <span class="text-red-500">*</span></span>
                <input name="matricule" value="{{ old('matricule', $etudiant->matricule) }}" required placeholder="2025-0001" class="champ"/></label>
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Groupe</span>
                <input name="groupe" value="{{ old('groupe', $etudiant->groupe) }}" placeholder="Groupe A" class="champ"/></label>
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Prénom <span class="text-red-500">*</span></span>
                <input name="prenom" value="{{ old('prenom', $etudiant->prenom) }}" required class="champ"/></label>
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Nom <span class="text-red-500">*</span></span>
                <input name="nom" value="{{ old('nom', $etudiant->nom) }}" required class="champ"/></label>
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Adresse Email</span>
                <input type="email" name="email" value="{{ old('email', $etudiant->email) }}" placeholder="prenom.nom@uahb.sn" class="champ"/></label>
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Date de naissance</span>
                <input type="date" name="date_naissance" value="{{ old('date_naissance', $etudiant->date_naissance?->format('Y-m-d')) }}" class="champ"/></label>
        </div>
        <div class="flex items-center gap-2 px-6 py-4 border-y border-[#e7ebf3]">
            <span class="material-symbols-outlined text-primary">school</span>
            <h3 class="font-bold">Inscription</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 p-6">
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Niveau / Filière <span class="text-red-500">*</span></span>
                <select name="niveau_id" required class="champ">
                    <option value="">Sélectionner un niveau</option>
                    @foreach($niveaux as $niveau)
                        <option value="{{ $niveau->id }}" @selected(old('niveau_id', $etudiant->niveau_id) == $niveau->id)>{{ $niveau->libelle }}</option>
                    @endforeach
                </select></label>
            <label class="flex flex-col gap-2"><span class="text-sm font-medium">Année académique <span class="text-red-500">*</span></span>
                <select name="annee_academique_id" required class="champ">
                    @foreach($annees as $annee)
                        <option value="{{ $annee->id }}" @selected(old('annee_academique_id', $etudiant->annee_academique_id) == $annee->id)>{{ $annee->libelle }}</option>
                    @endforeach
                </select></label>
            <label class="flex flex-col gap-2 md:col-span-2">
                <span class="text-sm font-medium">Modules suivis <span class="text-red-500">*</span></span>
                <button id="toggle-module-picker" type="button" aria-expanded="{{ $edition || old('module_ids') || $errors->has('module_ids') ? 'true' : 'false' }}"
                        class="self-start h-10 px-4 rounded-lg border border-[#cfd7e7] bg-white text-sm font-bold text-primary hover:bg-blue-50">
                    Choisir les modules
                </button>
                <div id="module-picker" @unless($edition || old('module_ids') || $errors->has('module_ids')) hidden @endunless
                     class="rounded-lg border border-[#cfd7e7] bg-[#f8f9fc] p-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach($modules as $module)
                        @php
                            $moduleSelectionne = in_array((int) $module->id, $modulesSelectionnes, true);
                            $enseignantIndisponible = ! $module->responsable
                                || $module->responsable->role !== 'enseignant'
                                || ! $module->responsable->actif;
                            $moduleIndisponible = $module->statut !== 'actif' || $module->cloture || $enseignantIndisponible;
                        @endphp
                        <label data-niveau="{{ $module->semestre?->niveau_id }}"
                               class="module-option flex items-start gap-2 rounded-lg border border-[#e7ebf3] bg-white p-3 text-sm">
                            @if($moduleIndisponible && $moduleSelectionne)
                                <input type="hidden" name="module_ids[]" value="{{ $module->id }}"/>
                            @endif
                            <input type="checkbox" name="module_ids[]" value="{{ $module->id }}"
                                   @checked($moduleSelectionne) @disabled($moduleIndisponible)
                                   data-indisponible="{{ $moduleIndisponible ? 'true' : 'false' }}"
                                   class="mt-0.5 rounded border-[#cfd7e7] text-primary"/>
                            <span>
                                <b>{{ $module->code }}</b> — {{ $module->intitule }}
                                <span class="text-xs text-[#4c669a]">· {{ $module->semestre?->code }}</span>
                                @if($enseignantIndisponible)
                                    <span class="text-xs text-amber-700">(enseignant actif à affecter)</span>
                                @elseif($moduleIndisponible)
                                    <span class="text-xs text-amber-700">(inscription historique)</span>
                                @else
                                    <span class="text-xs text-[#4c669a]">· {{ $module->responsable->nom_complet }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                    </div>
                    <p id="module-picker-empty" class="hidden py-3 text-sm text-[#4c669a]">Aucun module actif n'est disponible pour ce niveau.</p>
                </div>
                <span id="module-selection-count" class="text-xs text-[#4c669a]" aria-live="polite"></span>
                @error('module_ids')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                <span class="text-xs text-[#4c669a]">Choisissez des modules du niveau sélectionné avec un enseignant actif responsable. L'étudiant apparaîtra dans sa saisie de notes.</span>
            </label>
        </div>
        <div class="flex justify-end gap-3 px-6 py-4 border-t border-[#e7ebf3] bg-[#f8f9fc] rounded-b-xl">
            <a href="{{ route('etudiants.index') }}" class="h-10 px-5 flex items-center rounded-lg border border-[#cfd7e7] bg-white text-sm font-medium">Annuler</a>
            <button type="submit" class="flex items-center gap-2 h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold hover:bg-blue-700">
                <span class="material-symbols-outlined text-[20px]">{{ $edition ? 'save' : 'person_add' }}</span>
                {{ $edition ? 'Enregistrer' : "Ajouter l'étudiant" }}
            </button>
        </div>
    </form>
</div>
<script>
    const niveauSelect = document.querySelector('select[name="niveau_id"]');
    const modulePicker = document.getElementById('module-picker');
    const moduleButton = document.getElementById('toggle-module-picker');
    const moduleCount = document.getElementById('module-selection-count');
    const moduleEmpty = document.getElementById('module-picker-empty');

    function filtrerModulesParNiveau() {
        const options = modulePicker.querySelectorAll('.module-option');
        let disponibles = 0;
        for (const option of options) {
            const correspond = option.dataset.niveau === niveauSelect.value;
            const checkbox = option.querySelector('input[type="checkbox"]');
            const hiddenInput = option.querySelector('input[type="hidden"]');
            option.hidden = !correspond;
            checkbox.disabled = !correspond || checkbox.dataset.indisponible === 'true';
            if (hiddenInput) hiddenInput.disabled = !correspond;
            if (!correspond) checkbox.checked = false;
            if (correspond) disponibles++;
        }
        moduleEmpty.classList.toggle('hidden', disponibles > 0);
        mettreAJourNombreModules();
    }

    function mettreAJourNombreModules() {
        const selectionnes = Array.from(modulePicker.querySelectorAll('.module-option:not([hidden])'))
            .reduce((total, option) => total + Number(
                option.querySelector('input[type="checkbox"]').checked
                || Boolean(option.querySelector('input[type="hidden"]:not(:disabled)'))
            ), 0);
        moduleCount.textContent = `${selectionnes} module(s) sélectionné(s)`;
    }

    moduleButton.addEventListener('click', () => {
        modulePicker.hidden = !modulePicker.hidden;
        moduleButton.setAttribute('aria-expanded', String(!modulePicker.hidden));
    });
    niveauSelect.addEventListener('change', filtrerModulesParNiveau);
    modulePicker.addEventListener('change', mettreAJourNombreModules);
    filtrerModulesParNiveau();
</script>
@endsection
