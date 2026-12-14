@extends('layouts.app')
@section('titre', 'Recherche avancée')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Moteur de recherche avancé</h1>
    <p class="text-[#4c669a] mt-1">Recherchez par étudiant, département, filière, module ou période d'examen.</p>
</div>

<form method="GET" class="bg-white rounded-xl border border-[#e7ebf3] p-5 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Mot-clé général</span>
        <input name="q" value="{{ request('q') }}" placeholder="Code, nom, fichier, OCR..." class="champ"/></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Étudiant (Nom ou Matricule)</span>
        <input name="etudiant" value="{{ request('etudiant') }}" placeholder="Ex : 2023-0492 ou DIALLO" class="champ"/></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Département</span>
        <select name="departement_id" class="champ"><option value="">Tous</option>@foreach($departements as $d)<option value="{{ $d->id }}" @selected(request('departement_id') == $d->id)>{{ $d->nom }}</option>@endforeach</select></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Filière</span>
        <select name="filiere_id" class="champ"><option value="">Toutes</option>@foreach($filieres as $f)<option value="{{ $f->id }}" @selected(request('filiere_id') == $f->id)>{{ $f->nom }}</option>@endforeach</select></label>

    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Module</span>
        <select name="module_id" class="champ"><option value="">Tous</option>@foreach($listeModules as $m)<option value="{{ $m->id }}" @selected(request('module_id') == $m->id)>{{ $m->code }} — {{ $m->intitule }}</option>@endforeach</select></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Année académique</span>
        <select name="annee_academique_id" class="champ"><option value="">Toutes</option>@foreach($annees as $a)<option value="{{ $a->id }}" @selected(request('annee_academique_id') == $a->id)>{{ $a->libelle }}</option>@endforeach</select></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Session d'examen</span>
        <select name="session" class="champ"><option value="">Toutes</option><option value="normale" @selected(request('session') === 'normale')>Normale</option><option value="rattrapage" @selected(request('session') === 'rattrapage')>Rattrapage</option></select></label>
    <div class="grid grid-cols-2 gap-2">
        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Du</span><input type="date" name="date_debut" value="{{ request('date_debut') }}" class="champ"/></label>
        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Au</span><input type="date" name="date_fin" value="{{ request('date_fin') }}" class="champ"/></label>
    </div>

    <div class="md:col-span-4 flex justify-end gap-2">
        <a href="{{ route('recherche') }}" class="h-10 px-4 rounded-lg border border-[#cfd7e7] text-sm flex items-center">Réinitialiser</a>
        <button class="h-10 px-6 rounded-lg bg-primary text-white text-sm font-bold">Rechercher</button>
    </div>
</form>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    @if(in_array(auth()->user()->role, ['administrateur', 'scolarite', 'chef_filiere'], true))
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
        <h3 class="font-bold mb-3 flex items-center gap-2"><span class="material-symbols-outlined text-primary">groups</span> Étudiants ({{ $etudiants->count() }})</h3>
        <ul class="divide-y divide-[#e7ebf3] text-sm">
            @forelse($etudiants as $e)
                <li class="py-2.5 flex items-center justify-between">
                    <div>
                        @if(in_array(auth()->user()->role, ['administrateur', 'scolarite'], true))
                            <a href="{{ route('etudiants.show', $e) }}" class="font-medium hover:text-primary">{{ $e->nom_complet }}</a>
                        @else
                            <span class="font-medium">{{ $e->nom_complet }}</span>
                        @endif
                        <p class="text-xs text-[#4c669a]">{{ $e->matricule }} · {{ $e->niveau?->libelle }} · {{ $e->annee?->libelle }}</p>
                    </div>
                </li>
            @empty
                <li class="py-3 text-[#4c669a]">Aucun étudiant trouvé.</li>
            @endforelse
        </ul>
    </div>
    @endif

    <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
        <h3 class="font-bold mb-3 flex items-center gap-2"><span class="material-symbols-outlined text-primary">view_module</span> Modules ({{ $modules->count() }})</h3>
        <ul class="divide-y divide-[#e7ebf3] text-sm">
            @forelse($modules as $m)
                <li class="py-2.5 flex items-center justify-between">
                    <div>
                        <a href="{{ route('notes.index', ['module_id' => $m->id]) }}" class="font-medium hover:text-primary">{{ $m->code }} — {{ $m->intitule }}</a>
                        <p class="text-xs text-[#4c669a]">{{ $m->filiere?->departement?->nom }} · {{ $m->filiere?->nom }} · {{ $m->semestre?->code }}</p>
                    </div>
                </li>
            @empty
                <li class="py-3 text-[#4c669a]">Aucun module trouvé.</li>
            @endforelse
        </ul>
    </div>

    <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
        <h3 class="font-bold mb-3 flex items-center gap-2"><span class="material-symbols-outlined text-primary">description</span> Feuilles scannées ({{ $feuilles->count() }})</h3>
        <ul class="divide-y divide-[#e7ebf3] text-sm">
            @forelse($feuilles as $f)
                <li class="py-2.5 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium truncate">{{ $f->nom_fichier }}</p>
                        <p class="text-xs text-[#4c669a]">{{ $f->module?->code }} · {{ ucfirst($f->session) }} · {{ $f->date_examen?->format('d/m/Y') ?? $f->annee?->libelle }}</p>
                    </div>
                    <a href="{{ route('importation.fichier', $f) }}" target="_blank" class="text-primary text-xs font-bold shrink-0">Voir</a>
                </li>
            @empty
                <li class="py-3 text-[#4c669a]">Aucune feuille trouvée.</li>
            @endforelse
        </ul>
    </div>
</div>

@if($notes->isNotEmpty())
<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold">Notes correspondantes ({{ $notes->count() }})</div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-4 py-2.5">Étudiant</th><th class="px-4 py-2.5">Module</th><th class="px-4 py-2.5">Session</th><th class="px-4 py-2.5 text-center">Moyenne</th><th class="px-4 py-2.5">Statut</th></tr>
        </thead>
        <tbody>
        @foreach($notes as $n)
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-4 py-2.5">{{ $n->etudiant?->nom_complet }} <span class="text-xs text-[#4c669a]">({{ $n->etudiant?->matricule }})</span></td>
                <td class="px-4 py-2.5">{{ $n->module?->code }} — {{ $n->module?->intitule }}</td>
                <td class="px-4 py-2.5">{{ ucfirst($n->session) }}</td>
                <td class="px-4 py-2.5 text-center font-bold">{{ $n->moyenne !== null ? number_format($n->moyenne, 2, ',', '') : '—' }}</td>
                <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded-full text-xs {{ \App\Models\Note::COULEURS[$n->statut] ?? '' }}">{{ \App\Models\Note::STATUTS[$n->statut] ?? $n->statut }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
@endsection
