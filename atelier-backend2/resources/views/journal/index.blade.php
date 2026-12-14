@extends('layouts.app')
@section('titre', "Journal d'audit")
@section('contenu')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold tracking-tight">Journal d'audit</h1>
        <p class="text-[#4c669a] mt-1">Qui a fait quoi, quand et pourquoi.</p>
    </div>
    <a href="{{ route('journal.csv', request()->query()) }}" class="h-10 px-4 rounded-lg bg-green-600 text-white text-sm font-bold inline-flex items-center gap-2">
        <span class="material-symbols-outlined text-[18px]">download</span> Exporter CSV
    </a>
</div>

<form method="GET" class="bg-white rounded-xl border border-[#e7ebf3] p-4 grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Action</span>
        <input name="action" value="{{ request('action') }}" placeholder="Ex : validation, modification..." class="champ"/></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Utilisateur</span>
        <select name="user_id" class="champ"><option value="">Tous</option>@foreach($utilisateurs as $u)<option value="{{ $u->id }}" @selected(request('user_id') == $u->id)>{{ $u->nom_complet }}</option>@endforeach</select></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Élément cible</span>
        <select name="cible_type" class="champ"><option value="">Tous</option>@foreach($cibles as $c)<option value="{{ $c }}" @selected(request('cible_type') === $c)>{{ $c }}</option>@endforeach</select></label>
    <div class="grid grid-cols-2 gap-2">
        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Du</span><input type="date" name="date_debut" value="{{ request('date_debut') }}" class="champ"/></label>
        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Au</span><input type="date" name="date_fin" value="{{ request('date_fin') }}" class="champ"/></label>
    </div>
    <button class="h-11 px-4 rounded-lg bg-primary text-white text-sm font-bold">Filtrer</button>
</form>

<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Utilisateur</th><th class="px-4 py-3">Action</th><th class="px-4 py-3">Élément</th><th class="px-4 py-3">Avant</th><th class="px-4 py-3">Après</th><th class="px-4 py-3">Motif</th><th class="px-4 py-3">IP</th></tr></thead>
        <tbody>
        @forelse($entrees as $e)
            <tr class="border-t border-[#e7ebf3] align-top">
                <td class="px-4 py-3 whitespace-nowrap">{{ \Carbon\Carbon::parse($e->created_at)->format('d/m/Y H:i:s') }}</td>
                <td class="px-4 py-3">{{ $e->prenom }} {{ $e->nom }}</td>
                <td class="px-4 py-3 font-medium">{{ str_replace('_', ' ', $e->action) }}</td>
                <td class="px-4 py-3">{{ $e->cible_type }} {{ $e->cible_id ? '#'.$e->cible_id : '' }}</td>
                <td class="px-4 py-3 text-xs text-[#4c669a] max-w-56 break-words">{{ \Illuminate\Support\Str::limit($e->anciennes_valeurs, 120) }}</td>
                <td class="px-4 py-3 text-xs text-[#4c669a] max-w-56 break-words">{{ \Illuminate\Support\Str::limit($e->nouvelles_valeurs, 120) }}</td>
                <td class="px-4 py-3">{{ $e->motif }}</td>
                <td class="px-4 py-3 text-xs">{{ $e->adresse_ip }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-5 py-8 text-center text-[#4c669a]">Journal vide.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div>{{ $entrees->links() }}</div>
@endsection
