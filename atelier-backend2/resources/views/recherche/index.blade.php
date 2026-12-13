@extends('layouts.app')
@section('titre', 'Recherche globale')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Résultats de recherche</h1>
    <p class="text-[#4c669a] mt-1">{{ $terme !== '' ? "Recherche pour « {$terme} »" : 'Saisissez un mot-clé dans la barre de recherche.' }}</p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    @if(in_array(auth()->user()->role, ['administrateur', 'scolarite'], true))
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
        <h3 class="font-bold mb-3 flex items-center gap-2"><span class="material-symbols-outlined text-primary">groups</span> Étudiants ({{ $etudiants->count() }})</h3>
        <ul class="divide-y divide-[#e7ebf3] text-sm">
            @forelse($etudiants as $e)
                <li class="py-2.5 flex items-center justify-between">
                    <div>
                        <a href="{{ route('etudiants.show', $e) }}" class="font-medium hover:text-primary">{{ $e->nom_complet }}</a>
                        <p class="text-xs text-[#4c669a]">{{ $e->matricule }} · {{ $e->niveau?->libelle }}</p>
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
                        <p class="text-xs text-[#4c669a]">{{ $m->filiere?->nom }} · {{ $m->semestre?->code }}</p>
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
                        <p class="text-xs text-[#4c669a]">{{ $f->module?->code }} · {{ ucfirst($f->session) }}</p>
                    </div>
                    <a href="{{ route('importation.fichier', $f) }}" target="_blank" class="text-primary text-xs font-bold shrink-0">Voir</a>
                </li>
            @empty
                <li class="py-3 text-[#4c669a]">Aucune feuille trouvée.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
