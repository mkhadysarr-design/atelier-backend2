@extends('layouts.app')
@section('titre', 'Fiche étudiant')
@section('contenu')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <a href="{{ route('etudiants.index') }}" class="text-sm text-[#4c669a] hover:text-primary">← Retour aux étudiants</a>
        <h1 class="text-3xl font-bold tracking-tight mt-2">{{ $etudiant->nom_complet }}</h1>
        <p class="text-[#4c669a] mt-1">Matricule {{ $etudiant->matricule }}</p>
    </div>
    <a href="{{ route('etudiants.edit', $etudiant) }}" class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold inline-flex items-center gap-2">
        <span class="material-symbols-outlined text-[20px]">edit</span> Modifier
    </a>
</div>

<section class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
        <h2 class="font-bold mb-4">Informations personnelles</h2>
        <dl class="grid grid-cols-2 gap-y-3 text-sm">
            <dt class="text-[#4c669a]">Prénom</dt><dd>{{ $etudiant->prenom }}</dd>
            <dt class="text-[#4c669a]">Nom</dt><dd>{{ $etudiant->nom }}</dd>
            <dt class="text-[#4c669a]">Email</dt><dd>{{ $etudiant->email ?: '—' }}</dd>
            <dt class="text-[#4c669a]">Date de naissance</dt><dd>{{ $etudiant->date_naissance?->format('d/m/Y') ?? '—' }}</dd>
        </dl>
    </div>
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
        <h2 class="font-bold mb-4">Inscription</h2>
        <dl class="grid grid-cols-2 gap-y-3 text-sm">
            <dt class="text-[#4c669a]">Filière</dt><dd>{{ $etudiant->niveau?->filiere?->nom ?? '—' }}</dd>
            <dt class="text-[#4c669a]">Niveau</dt><dd>{{ $etudiant->niveau?->libelle ?? '—' }}</dd>
            <dt class="text-[#4c669a]">Groupe</dt><dd>{{ $etudiant->groupe ?: '—' }}</dd>
            <dt class="text-[#4c669a]">Année académique</dt><dd>{{ $etudiant->annee?->libelle ?? '—' }}</dd>
            <dt class="text-[#4c669a]">Modules</dt>
            <dd>{{ $etudiant->modules->where('pivot.annee_academique_id', $etudiant->annee_academique_id)->pluck('code')->join(', ') ?: '—' }}</dd>
        </dl>
    </div>
</section>

<section class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-5 py-4 border-b border-[#e7ebf3]">
        <h2 class="font-bold">Historique des notes</h2>
    </div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-5 py-3">Module</th><th class="px-5 py-3">Session</th><th class="px-5 py-3">Moyenne</th><th class="px-5 py-3">Statut</th></tr>
        </thead>
        <tbody>
            @forelse($etudiant->notes->sortByDesc('updated_at') as $note)
                <tr class="border-t border-[#e7ebf3]">
                    <td class="px-5 py-3">{{ $note->module?->code }} — {{ $note->module?->intitule }}</td>
                    <td class="px-5 py-3">{{ ucfirst($note->session) }}</td>
                    <td class="px-5 py-3">{{ $note->moyenne !== null ? number_format($note->moyenne, 2, ',', ' ') : '—' }}</td>
                    <td class="px-5 py-3">{{ \App\Models\Note::STATUTS[$note->statut] ?? $note->statut }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-5 py-8 text-center text-[#4c669a]">Aucune note enregistrée.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
@endsection
