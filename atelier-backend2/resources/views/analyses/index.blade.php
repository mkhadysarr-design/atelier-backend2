@extends('layouts.app')
@section('titre', 'Analyses IA & Intégrations')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">IA d'Analyse des Notes &amp; Intégrations API</h1>
    <p class="text-[#4c669a] mt-1">Détection statistique d'anomalies, prédictions de réussite et connecteurs SIE / plateformes d'examens.</p>
</div>

<form method="GET" class="bg-white rounded-xl border border-[#e7ebf3] p-4 flex flex-wrap gap-3 items-end">
    <label class="flex flex-col gap-1 flex-1 min-w-64"><span class="text-xs font-medium text-[#4c669a]">Module analysé</span>
        <select name="module_id" onchange="this.form.submit()" class="champ">
            @foreach($modules as $m)
                <option value="{{ $m->id }}" @selected($module?->id === $m->id)>{{ $m->code }} — {{ $m->intitule }} ({{ $m->semestre?->niveau?->code }})</option>
            @endforeach
        </select></label>
    <button class="h-11 px-5 rounded-lg bg-primary text-white text-sm font-bold">Analyser</button>
</form>

@if($module && $analyse)
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @foreach([
        ['Effectif noté', $analyse['statistiques']['effectif']],
        ['Moyenne module', $analyse['statistiques']['moyenne'] !== null ? number_format($analyse['statistiques']['moyenne'], 2, ',', '').' / 20' : '—'],
        ['Écart-type', number_format($analyse['statistiques']['ecart_type'], 2, ',', '')],
        ['Taux de réussite', number_format($analyse['statistiques']['taux_reussite'], 1, ',', '').' %'],
    ] as [$label, $val])
        <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
            <p class="text-xs text-[#4c669a]">{{ $label }}</p>
            <p class="text-2xl font-bold mt-1">{{ $val }}</p>
        </div>
    @endforeach
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-white rounded-xl border border-[#e7ebf3] overflow-hidden">
        <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold flex items-center gap-2"><span class="material-symbols-outlined text-red-600">troubleshoot</span> Anomalies détectées ({{ count($analyse['anomalies']) }})</div>
        <div class="divide-y divide-[#e7ebf3]">
            @forelse($analyse['anomalies'] as $an)
                <div class="p-4 flex items-start gap-3">
                    <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $an['gravite'] === 'elevee' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ ucfirst($an['gravite']) }}</span>
                    <div>
                        <p class="text-sm font-bold">{{ $an['type'] }} — {{ $an['etudiant'] }}</p>
                        <p class="text-xs text-[#4c669a] mt-0.5">{{ $an['detail'] }}</p>
                    </div>
                </div>
            @empty
                <p class="p-6 text-sm text-[#4c669a]">Aucune anomalie statistique détectée sur ce module.</p>
            @endforelse
        </div>
    </div>

    <div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
        <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">trending_up</span> Prédictions de risque d'ajournement</div>
        <table class="w-full text-xs">
            <thead class="bg-[#f8f9fc] text-[#4c669a] text-left"><tr><th class="px-4 py-2.5">Étudiant</th><th class="px-4 py-2.5 text-center">CC</th><th class="px-4 py-2.5">Risque</th><th class="px-4 py-2.5">Recommandation</th></tr></thead>
            <tbody>
            @foreach($analyse['predictions'] as $p)
                <tr class="border-t border-[#e7ebf3]">
                    <td class="px-4 py-2.5 font-medium">{{ $p['etudiant']->nom_complet }}</td>
                    <td class="px-4 py-2.5 text-center">{{ $p['moyenne_cc'] !== null ? number_format($p['moyenne_cc'], 2, ',', '') : '—' }}</td>
                    <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded-full font-bold {{ ['eleve' => 'bg-red-100 text-red-700', 'modere' => 'bg-amber-100 text-amber-700', 'faible' => 'bg-green-100 text-green-700'][$p['risque']] }}">{{ ucfirst($p['risque']) }}</span></td>
                    <td class="px-4 py-2.5 text-[#4c669a]">{{ $p['message'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@endsection
