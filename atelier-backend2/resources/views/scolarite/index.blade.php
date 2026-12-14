@extends('layouts.app')
@section('titre', 'Portail Scolarité / Département')
@section('contenu')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold tracking-tight">Portail Scolarité &amp; Départements</h1>
        <p class="text-[#4c669a] mt-1">Contrôle global des notes par filière, suivi des modules non clôturés et préparation des PV &amp; bulletins.</p>
    </div>
    <form method="GET" class="flex items-center gap-2">
        <select name="annee_academique_id" onchange="this.form.submit()" class="champ !h-10">
            @foreach($annees as $a)<option value="{{ $a->id }}" @selected($annee?->id === $a->id)>{{ $a->libelle }}{{ $a->en_cours ? ' (En cours)' : '' }}</option>@endforeach
        </select>
    </form>
</div>

{{-- Contrôle global par filière --}}
<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">domain</span> Contrôle global par filière</div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr>
                <th class="px-5 py-3">Filière / Département</th>
                <th class="px-4 py-3 text-center">Modules clôturés</th>
                <th class="px-4 py-3 text-center">Saisies / Attendues</th>
                <th class="px-4 py-3 text-center">Soumises</th>
                <th class="px-4 py-3 text-center">Validées</th>
                <th class="px-4 py-3 text-center">Rejetées</th>
                <th class="px-4 py-3">Avancement</th>
                <th class="px-5 py-3 text-right">PV &amp; Bulletins</th>
            </tr>
        </thead>
        <tbody>
        @forelse($resumeFilieres as $r)
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-5 py-3">
                    <p class="font-bold">{{ $r['filiere']->code }} — {{ $r['filiere']->nom }}</p>
                    <p class="text-xs text-[#4c669a]">{{ $r['filiere']->departement?->nom }}{{ $r['filiere']->responsable ? ' · Chef : '.$r['filiere']->responsable->nom_complet : '' }}</p>
                </td>
                <td class="px-4 py-3 text-center font-medium">{{ $r['clotures'] }} / {{ $r['nb_modules'] }}</td>
                <td class="px-4 py-3 text-center">{{ $r['saisies'] }} / {{ $r['attendues'] }}</td>
                <td class="px-4 py-3 text-center text-amber-700 font-bold">{{ $r['soumises'] }}</td>
                <td class="px-4 py-3 text-center text-green-700 font-bold">{{ $r['validees'] }}</td>
                <td class="px-4 py-3 text-center text-red-600 font-bold">{{ $r['rejetees'] }}</td>
                <td class="px-4 py-3">
                    <div class="w-28">
                        <div class="flex justify-between text-xs mb-1"><span>{{ $r['taux_validation'] }}%</span></div>
                        <div class="w-full h-1.5 bg-[#e7ebf3] rounded-full"><div class="h-1.5 bg-primary rounded-full" style="width: {{ min(100, $r['taux_validation']) }}%"></div></div>
                    </div>
                </td>
                <td class="px-5 py-3 text-right">
                    @php $premierSemestre = $r['semestres']->first(); @endphp
                    @if($premierSemestre)
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('exports.pv', ['semestre_id' => $premierSemestre->id]) }}" target="_blank" class="px-2.5 py-1 rounded border border-[#cfd7e7] text-xs font-bold hover:border-primary">PV</a>
                            <a href="{{ route('exports.bulletins', ['semestre_id' => $premierSemestre->id]) }}" target="_blank" class="px-2.5 py-1 rounded bg-primary text-white text-xs font-bold">Bulletins</a>
                        </div>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-5 py-8 text-center text-[#4c669a]">Aucune filière disponible.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

{{-- Modules non clôturés --}}
<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-6 py-4 border-b border-[#e7ebf3] flex items-center justify-between">
        <div>
            <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-amber-600">pending_actions</span> Modules non clôturés ({{ count($modulesNonClotures) }})</h3>
            <p class="text-xs text-[#4c669a]">Identifiez les modules restant à saisir, valider ou clôturer avant les délibérations.</p>
        </div>
    </div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-5 py-3">Module</th><th class="px-4 py-3">Filière / Semestre</th><th class="px-4 py-3">Enseignant</th><th class="px-4 py-3 text-center">Saisies</th><th class="px-4 py-3 text-center">Validées</th><th class="px-4 py-3">État</th><th class="px-5 py-3 text-right">Actions</th></tr>
        </thead>
        <tbody>
        @forelse($modulesNonClotures as $item)
            @php $m = $item['module']; @endphp
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-5 py-3 font-medium">{{ $m->code }} — {{ $m->intitule }}</td>
                <td class="px-4 py-3 text-xs text-[#4c669a]">{{ $item['filiere']->code }} · {{ $m->semestre?->niveau?->code }} {{ $m->semestre?->code }}</td>
                <td class="px-4 py-3">{{ $m->responsable?->nom_complet ?? 'Non assigné' }}</td>
                <td class="px-4 py-3 text-center">{{ $item['saisies'] }} / {{ $item['attendues'] }}</td>
                <td class="px-4 py-3 text-center font-bold">{{ $item['validees'] }}</td>
                <td class="px-4 py-3">
                    @if($item['pret_cloture'])
                        <span class="px-2 py-1 rounded-full text-xs bg-green-100 text-green-700 font-medium">Prêt à clôturer</span>
                    @elseif($item['rejetees'] > 0)
                        <span class="px-2 py-1 rounded-full text-xs bg-red-100 text-red-700 font-medium">{{ $item['rejetees'] }} rejet(s)</span>
                    @else
                        <span class="px-2 py-1 rounded-full text-xs bg-amber-100 text-amber-700 font-medium">En cours</span>
                    @endif
                </td>
                <td class="px-5 py-3">
                    <div class="flex justify-end gap-2">
                        <a href="{{ route('notes.index', ['module_id' => $m->id]) }}" class="px-2.5 py-1 rounded border border-[#cfd7e7] text-xs font-medium">Notes</a>
                        <a href="{{ route('validation.index', ['module_id' => $m->id, 'statut' => 'tous']) }}" class="px-2.5 py-1 rounded border border-[#cfd7e7] text-xs font-medium">Valider</a>
                        <form method="POST" action="{{ route('organisation.modules.cloturer', $m) }}">
                            @csrf @method('PATCH')
                            <button class="px-2.5 py-1 rounded bg-primary text-white text-xs font-bold">Clôturer</button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-5 py-8 text-center text-[#4c669a]">Tous les modules actifs sont clôturés.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
