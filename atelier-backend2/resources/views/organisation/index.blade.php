@extends('layouts.app')
@section('titre', 'Filières & Modules')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Configuration Académique</h1>
    <p class="text-[#4c669a] mt-1">Département → Filière → Niveau → Semestre → Module · Droits d'accès, documents associés et historique.</p>
</div>

{{-- Modules --}}
<div class="bg-white rounded-xl border border-[#e7ebf3]">
    <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-b border-[#e7ebf3]">
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">view_module</span> Modules ({{ $modules->total() }})</h3>
        <form method="GET" class="flex flex-wrap gap-2">
            <input name="recherche" value="{{ request('recherche') }}" placeholder="Code, intitulé ou enseignant" class="champ !h-9"/>
            <select name="filiere_id" class="champ !h-9">
                <option value="">Toutes filières</option>
                @foreach($filieres as $f)<option value="{{ $f->id }}" @selected(request('filiere_id') == $f->id)>{{ $f->nom }}</option>@endforeach
            </select>
            <select name="statut" class="champ !h-9">
                <option value="">Tous statuts</option>
                @foreach(\App\Models\Module::STATUTS as $k => $v)<option value="{{ $k }}" @selected(request('statut') === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="tri" class="champ !h-9">
                <option value="code" @selected(request('tri') === 'code')>Tri : Code</option>
                <option value="intitule" @selected(request('tri') === 'intitule')>Tri : Intitulé</option>
                <option value="statut" @selected(request('tri') === 'statut')>Tri : Statut</option>
            </select>
            <button class="h-9 px-4 rounded-lg bg-primary text-white text-sm font-medium">Filtrer</button>
        </form>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-5 py-3">Code</th><th class="px-5 py-3">Module</th><th class="px-5 py-3">Responsable</th><th class="px-5 py-3">Semestre</th>
                <th class="px-5 py-3">Coef / Crédits</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3 text-right">Actions</th></tr>
        </thead>
        <tbody>
        @forelse($modules as $m)
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-5 py-3 font-mono font-medium">{{ $m->code }}</td>
                <td class="px-5 py-3"><p class="font-medium">{{ $m->intitule }}</p><p class="text-xs text-[#4c669a]">{{ $m->filiere?->nom }}</p></td>
                <td class="px-5 py-3">{{ $m->responsable?->nom_complet ?? 'Non assigné' }}</td>
                <td class="px-5 py-3">{{ $m->semestre?->code }} <span class="text-xs text-[#4c669a]">{{ $m->semestre?->niveau?->code }}</span></td>
                <td class="px-5 py-3">{{ $m->coefficient }} / {{ $m->credits }}</td>
                <td class="px-5 py-3">
                    <span class="px-2 py-1 rounded-full text-xs font-medium {{ ['actif' => 'bg-green-100 text-green-700', 'en_attente' => 'bg-amber-100 text-amber-700', 'archive' => 'bg-gray-100 text-gray-600'][$m->statut] ?? '' }}">{{ \App\Models\Module::STATUTS[$m->statut] ?? $m->statut }}</span>
                    @if($m->cloture)<span class="px-2 py-1 rounded-full text-xs bg-blue-100 text-blue-700">Clôturé</span>@endif
                </td>
                <td class="px-5 py-3">
                    <div class="flex justify-end gap-2">
                        <form method="POST" action="{{ route('organisation.modules.cloturer', $m) }}">
                            @csrf @method('PATCH')
                            <button title="{{ $m->cloture ? 'Rouvrir le module' : 'Clôturer le module' }}" class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-primary">
                                <span class="material-symbols-outlined text-[20px]">{{ $m->cloture ? 'lock_open' : 'lock' }}</span>
                            </button>
                        </form>
                        <a href="{{ route('organisation.modules.edit', $m) }}" class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-primary"><span class="material-symbols-outlined text-[20px]">edit</span></a>
                        <form method="POST" action="{{ route('organisation.modules.destroy', $m) }}" onsubmit="return confirm('Confirmer cette action sur le module ?')">
                            @csrf @method('DELETE')
                            <button title="{{ $m->notes_count || $m->feuilles_notes_count ? 'Archiver' : 'Supprimer' }}" class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-red-600"><span class="material-symbols-outlined text-[20px]">{{ $m->notes_count || $m->feuilles_notes_count ? 'archive' : 'delete' }}</span></button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-5 py-8 text-center text-[#4c669a]">Aucun module.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($modules->hasPages())
        <div class="px-6 py-4 border-t border-[#e7ebf3]">{{ $modules->links() }}</div>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <details class="bg-white rounded-xl border border-[#e7ebf3]" @if($errors->any()) open @endif>
        <summary class="px-6 py-4 font-bold cursor-pointer flex items-center gap-2"><span class="material-symbols-outlined text-primary">add_circle</span> Nouveau module</summary>
        <form method="POST" action="{{ route('organisation.modules.store') }}" class="px-6 pb-6 flex flex-col gap-4">
            @csrf
            @include('organisation._champs_module')
            <div><button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Créer le module</button></div>
        </form>
    </details>

    <details class="bg-white rounded-xl border border-[#e7ebf3]">
        <summary class="px-6 py-4 font-bold cursor-pointer flex items-center gap-2"><span class="material-symbols-outlined text-primary">upload_file</span> Importer des modules (CSV)</summary>
        <form method="POST" action="{{ route('organisation.modules.import_csv') }}" enctype="multipart/form-data" class="px-6 pb-6 flex flex-col gap-3">
            @csrf
            <p class="text-xs text-[#4c669a]">Colonnes attendues : <code class="font-mono bg-[#f8f9fc] px-1.5 py-0.5 rounded">code;intitule;filiere_code;semestre_code;niveau_code;coefficient;credits</code></p>
            <input type="file" name="fichier_csv" accept=".csv,.txt" required class="text-sm"/>
            <div><button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Importer le CSV</button></div>
        </form>
    </details>
</div>

{{-- Structure : départements, filières, niveaux, semestres --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    @php
        $blocs = [
            ['departement', 'Départements', 'apartment', $departements, fn ($d) => $d->code.' — '.$d->nom, fn ($d) => $d->filieres_count.' filière(s)'.($d->chef ? ' · Adm. '.$d->chef->nom_complet : '')],
            ['filiere', 'Filières', 'schema', $filieres, fn ($f) => $f->code.' — '.$f->nom, fn ($f) => $f->departement?->nom.($f->responsable ? ' · Resp. '.$f->responsable->nom_complet : '')],
            ['niveau', 'Niveaux', 'stairs', $niveaux, fn ($n) => $n->libelle, fn ($n) => $n->etudiants_count.' étudiant(s)'],
            ['semestre', 'Semestres', 'calendar_month', $semestres, fn ($s) => $s->code.' — '.$s->libelle, fn ($s) => $s->niveau?->libelle],
        ];
    @endphp
    @foreach($blocs as [$type, $titre, $icone, $liste, $libelle, $detail])
        <div class="bg-white rounded-xl border border-[#e7ebf3]">
            <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">{{ $icone }}</span>{{ $titre }}</div>
            <ul class="divide-y divide-[#e7ebf3]">
                @forelse($liste as $el)
                    <li class="px-6 py-2.5 flex items-center justify-between gap-3">
                        <div><p class="text-sm font-medium">{{ $libelle($el) }}</p><p class="text-xs text-[#4c669a]">{{ $detail($el) }}</p></div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('organisation.elements.edit', [$type, $el->id]) }}" title="Modifier" class="text-[#4c669a] hover:text-primary"><span class="material-symbols-outlined text-[20px]">edit</span></a>
                            <form method="POST" action="{{ route('organisation.destroy', [$type, $el->id]) }}" onsubmit="return confirm('Supprimer cet élément ? La suppression sera refusée s’il contient des données rattachées.')">
                                @csrf @method('DELETE')
                                <button title="Supprimer" class="text-[#4c669a] hover:text-red-600"><span class="material-symbols-outlined text-[20px]">delete</span></button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="px-6 py-4 text-sm text-[#4c669a]">Aucun élément.</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('organisation.'.($type === 'filiere' ? 'filieres' : ($type === 'niveau' ? 'niveaux' : $type.'s')).'.store') }}" class="px-6 py-4 border-t border-[#e7ebf3] bg-[#f8f9fc] rounded-b-xl flex flex-wrap gap-2 items-end">
                @csrf
                @if($type === 'departement')
                    <input name="code" value="{{ old('code') }}" placeholder="Code" required class="champ w-24"/>
                    <input name="nom" value="{{ old('nom') }}" placeholder="Nom du département" required class="champ flex-1"/>
                    <select name="chef_id" class="champ"><option value="">Responsable du département</option>@foreach($utilisateurs as $u)<option value="{{ $u->id }}" @selected(old('chef_id') == $u->id)>{{ $u->nom_complet }}</option>@endforeach</select>
                    <textarea name="description" placeholder="Description (facultatif)" class="champ w-full">{{ old('description') }}</textarea>
                @elseif($type === 'filiere')
                    <select name="departement_id" required class="champ"><option value="">Département</option>@foreach($departements as $d)<option value="{{ $d->id }}" @selected(old('departement_id') == $d->id)>{{ $d->nom }}</option>@endforeach</select>
                    <input name="code" value="{{ old('code') }}" placeholder="Code" required class="champ w-20"/>
                    <input name="nom" value="{{ old('nom') }}" placeholder="Nom" required class="champ flex-1"/>
                    <select name="responsable_id" class="champ"><option value="">Chef de filière</option>@foreach($chefsFiliere as $u)<option value="{{ $u->id }}" @selected(old('responsable_id') == $u->id)>{{ $u->nom_complet }}</option>@endforeach</select>
                @elseif($type === 'niveau')
                    <select name="filiere_id" required class="champ"><option value="">Filière</option>@foreach($filieres as $f)<option value="{{ $f->id }}" @selected(old('filiere_id') == $f->id)>{{ $f->nom }}</option>@endforeach</select>
                    <input name="code" value="{{ old('code') }}" placeholder="L1, M1…" required class="champ w-20"/>
                    <input name="libelle" value="{{ old('libelle') }}" placeholder="Licence 1 - …" required class="champ flex-1"/>
                @else
                    <select name="niveau_id" required class="champ"><option value="">Niveau</option>@foreach($niveaux as $n)<option value="{{ $n->id }}" @selected(old('niveau_id') == $n->id)>{{ $n->libelle }}</option>@endforeach</select>
                    <input name="code" value="{{ old('code') }}" placeholder="S1…" required class="champ w-20"/>
                    <input name="libelle" value="{{ old('libelle') }}" placeholder="Semestre 1" required class="champ flex-1"/>
                @endif
                <button class="h-11 px-4 rounded-lg bg-primary text-white text-sm font-bold">Ajouter</button>
            </form>
        </div>
    @endforeach
</div>

{{-- Documents associés (programme, règlements, barèmes) --}}
<div class="bg-white rounded-xl border border-[#e7ebf3]">
    <div class="px-6 py-4 border-b border-[#e7ebf3] flex items-center justify-between">
        <div>
            <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">folder_shared</span> Documents associés (Programmes, Règlements, Barèmes)</h3>
            <p class="text-xs text-[#4c669a]">Rattachés aux départements, filières ou modules et chiffrés au repos.</p>
        </div>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 p-6">
        <form method="POST" action="{{ route('organisation.documents.store') }}" enctype="multipart/form-data" class="flex flex-col gap-3 bg-[#f8f9fc] p-4 rounded-xl border border-[#e7ebf3]">
            @csrf
            <h4 class="font-bold text-sm">Ajouter un document</h4>
            <label class="flex flex-col gap-1"><span class="text-xs font-medium">Entité rattachée *</span>
                <select name="cible" required class="champ !h-9 text-xs">
                    <option value="">Choisir une entité</option>
                    @if(auth()->user()->role !== 'chef_filiere')
                        <optgroup label="Départements">
                            @foreach($departements as $d)<option value="departement:{{ $d->id }}">{{ $d->code }} — {{ $d->nom }}</option>@endforeach
                        </optgroup>
                    @endif
                    <optgroup label="Filières">
                        @foreach($filieres as $f)<option value="filiere:{{ $f->id }}">{{ $f->code }} — {{ $f->nom }}</option>@endforeach
                    </optgroup>
                    <optgroup label="Modules">
                        @foreach($allModules as $mod)<option value="module:{{ $mod->id }}">{{ $mod->code }} — {{ $mod->intitule }}</option>@endforeach
                    </optgroup>
                </select></label>
            <label class="flex flex-col gap-1"><span class="text-xs font-medium">Type *</span>
                <select name="type" required class="champ !h-9 text-xs">
                    @foreach(\App\Models\Document::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select></label>
            <label class="flex flex-col gap-1"><span class="text-xs font-medium">Titre *</span>
                <input name="titre" required placeholder="Ex : Programme L3 GL 2026" class="champ !h-9 text-xs"/></label>
            <label class="flex flex-col gap-1"><span class="text-xs font-medium">Fichier (PDF, Word, Image) *</span>
                <input type="file" name="fichier" required accept=".pdf,.doc,.docx,.png,.jpg,.jpeg" class="text-xs"/></label>
            <button class="h-10 rounded-lg bg-primary text-white text-sm font-bold">Chiffrer et ajouter</button>
        </form>

        <div class="lg:col-span-2 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
                    <tr><th class="px-4 py-2.5">Titre</th><th class="px-4 py-2.5">Type</th><th class="px-4 py-2.5">Entité</th><th class="px-4 py-2.5">Ajouté par</th><th class="px-4 py-2.5 text-right">Actions</th></tr>
                </thead>
                <tbody>
                @forelse($documents as $doc)
                    <tr class="border-t border-[#e7ebf3]">
                        <td class="px-4 py-2.5 font-medium">{{ $doc->titre }} @if($doc->chiffre)<span class="text-[11px] text-green-700 font-normal">🔒</span>@endif</td>
                        <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded-full text-xs bg-blue-50 text-primary">{{ \App\Models\Document::TYPES[$doc->type] ?? $doc->type }}</span></td>
                        <td class="px-4 py-2.5 text-xs text-[#4c669a]">{{ class_basename($doc->documentable_type) }} : {{ $doc->documentable?->nom ?? $doc->documentable?->intitule ?? '#'.$doc->documentable_id }}</td>
                        <td class="px-4 py-2.5 text-xs">{{ $doc->auteur?->nom_complet ?? '—' }}</td>
                        <td class="px-4 py-2.5">
                            <div class="flex justify-end gap-2">
                                <a href="{{ route('organisation.documents.download', $doc) }}" title="Télécharger" class="text-primary hover:underline text-xs font-bold">Télécharger</a>
                                <form method="POST" action="{{ route('organisation.documents.destroy', $doc) }}" onsubmit="return confirm('Supprimer ce document ?')">
                                    @csrf @method('DELETE')
                                    <button class="text-red-600 hover:underline text-xs font-bold">Supprimer</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-[#4c669a]">Aucun document associé.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Années académiques & Historique des opérations --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    @if(auth()->user()->role !== 'chef_filiere')
    <div class="bg-white rounded-xl border border-[#e7ebf3]">
        <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">event</span> Années académiques</div>
        <ul class="divide-y divide-[#e7ebf3]">
            @foreach($annees as $an)
                <li class="px-6 py-3 flex items-center justify-between gap-2 text-sm">
                    <div>
                        <p class="font-bold">{{ $an->libelle }}
                            @if($an->en_cours)<span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">En cours</span>@endif
                            @if($an->archivee)<span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">Archivée</span>@endif
                        </p>
                        <p class="text-xs text-[#4c669a]">{{ $an->date_debut?->format('d/m/Y') }} → {{ $an->date_fin?->format('d/m/Y') }}</p>
                    </div>
                    <div class="flex gap-2">
                        @unless($an->en_cours)
                            <form method="POST" action="{{ route('organisation.annees.activer', $an) }}">@csrf @method('PATCH')
                                <button class="px-2.5 py-1 rounded border border-[#cfd7e7] text-xs font-medium hover:border-primary">Activer</button>
                            </form>
                            <form method="POST" action="{{ route('organisation.annees.archiver', $an) }}">@csrf @method('PATCH')
                                <button class="px-2.5 py-1 rounded border border-[#cfd7e7] text-xs font-medium hover:border-primary">{{ $an->archivee ? 'Restaurer' : 'Archiver' }}</button>
                            </form>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('organisation.annees.store') }}" class="px-6 py-4 border-t border-[#e7ebf3] bg-[#f8f9fc] rounded-b-xl flex flex-wrap gap-2 items-end">
            @csrf
            <input name="libelle" placeholder="Ex : 2026-2027" required class="champ w-32"/>
            <input type="date" name="date_debut" required class="champ"/>
            <input type="date" name="date_fin" required class="champ"/>
            <label class="flex items-center gap-1.5 text-xs"><input type="checkbox" name="en_cours" value="1" class="rounded"/> Active</label>
            <button class="h-11 px-4 rounded-lg bg-primary text-white text-sm font-bold">Créer</button>
        </form>
    </div>
    @endif

    <div class="bg-white rounded-xl border border-[#e7ebf3] {{ auth()->user()->role === 'chef_filiere' ? 'lg:col-span-2' : '' }}">
        <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">history</span> Historique des opérations sur la structure</div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-[#f8f9fc] text-[#4c669a] text-left"><tr><th class="px-4 py-2.5">Date</th><th class="px-4 py-2.5">Acteur</th><th class="px-4 py-2.5">Opération</th><th class="px-4 py-2.5">Entité</th></tr></thead>
                <tbody>
                @forelse($historiqueOrganisation as $h)
                    <tr class="border-t border-[#e7ebf3]">
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ \Carbon\Carbon::parse($h->created_at)->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2.5">{{ $h->prenom }} {{ $h->nom }}</td>
                        <td class="px-4 py-2.5 font-medium">{{ str_replace('_', ' ', ucfirst($h->action)) }}</td>
                        <td class="px-4 py-2.5 text-[#4c669a]">{{ $h->cible_type }} #{{ $h->cible_id }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-[#4c669a]">Aucune opération enregistrée.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
