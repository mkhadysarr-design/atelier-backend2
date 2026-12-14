@extends('layouts.app')
@section('titre', 'Filières & Modules')
@section('contenu')
<div class="max-w-3xl w-full mx-auto flex flex-col gap-6">
    <div>
        <a href="{{ route('organisation.index') }}" class="text-sm text-[#4c669a] hover:text-primary flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Retour</a>
        <h1 class="text-3xl font-bold tracking-tight mt-2">Modifier le module {{ $module->code }}</h1>
    </div>
    <form method="POST" action="{{ route('organisation.modules.update', $module) }}" class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        @csrf @method('PUT')
        @include('organisation._champs_module')
        <div class="flex justify-end gap-3">
            <a href="{{ route('organisation.index') }}" class="h-10 px-5 flex items-center rounded-lg border border-[#cfd7e7] text-sm">Annuler</a>
            <button class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold">Enregistrer</button>
        </div>
    </form>

    @if(isset($historique) && $historique->isNotEmpty())
    <div class="bg-white rounded-xl border border-[#e7ebf3] overflow-hidden">
        <div class="px-6 py-3 border-b border-[#e7ebf3] font-bold text-sm">Historique des opérations sur ce module</div>
        <table class="w-full text-xs">
            <thead class="bg-[#f8f9fc] text-[#4c669a] text-left"><tr><th class="px-4 py-2">Date</th><th class="px-4 py-2">Utilisateur</th><th class="px-4 py-2">Action</th><th class="px-4 py-2">Détails</th></tr></thead>
            <tbody>
            @foreach($historique as $h)
                <tr class="border-t border-[#e7ebf3]">
                    <td class="px-4 py-2">{{ \Carbon\Carbon::parse($h->created_at)->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-2">{{ $h->prenom }} {{ $h->nom }}</td>
                    <td class="px-4 py-2 font-medium">{{ $h->action }}</td>
                    <td class="px-4 py-2 text-[#4c669a]">{{ \Illuminate\Support\Str::limit($h->nouvelles_valeurs, 120) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
