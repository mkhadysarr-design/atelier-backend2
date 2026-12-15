@extends('layouts.app')
@section('titre', 'Validation des Notes')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Consultation et Validation</h1>
    <p class="text-[#4c669a] mt-1">Workflow : Brouillon → Soumis → Validé → Verrouillé. Circuit multi-niveaux (Enseignant → Chef de filière → Responsable pédagogique) et historique complet.</p>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @foreach([['pending_actions', 'En attente', $compteurs['soumis'], 'text-amber-600 bg-amber-50'], ['check_circle', 'Validées aujourd\'hui', $compteurs['valide'], 'text-green-600 bg-green-50'], ['block', 'Rejetées', $compteurs['rejete'], 'text-red-600 bg-red-50'], ['functions', 'Total des notes', $compteurs['total'], 'text-primary bg-blue-50']] as [$i, $l, $v, $c])
        <div class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex items-center gap-4">
            <div class="size-11 rounded-lg flex items-center justify-center {{ $c }}"><span class="material-symbols-outlined">{{ $i }}</span></div>
            <div><p class="text-sm text-[#4c669a]">{{ $l }}</p><p class="text-2xl font-bold">{{ $v }}</p></div>
        </div>
    @endforeach
</div>

<form method="GET" class="bg-white rounded-xl border border-[#e7ebf3] p-4 flex flex-wrap gap-3 items-end">
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Filière</span>
        <select name="filiere_id" class="champ"><option value="">Toutes</option>@foreach($filieres as $f)<option value="{{ $f->id }}" @selected(request('filiere_id') == $f->id)>{{ $f->nom }}</option>@endforeach</select></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Module</span>
        <select name="module_id" class="champ"><option value="">Tous</option>@foreach($modules as $m)<option value="{{ $m->id }}" @selected(request('module_id') == $m->id)>{{ $m->code }} — {{ $m->intitule }}</option>@endforeach</select></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Statut</span>
        <select name="statut" class="champ"><option value="tous" @selected($statut === 'tous')>Tous les statuts</option>@foreach(\App\Models\Note::STATUTS as $k => $v)<option value="{{ $k }}" @selected($statut === $k)>{{ $v }}</option>@endforeach</select></label>
    <label class="flex flex-col gap-1 flex-1 min-w-48"><span class="text-xs font-medium text-[#4c669a]">Recherche</span>
        <input name="recherche" value="{{ request('recherche') }}" placeholder="Étudiant ou matricule" class="champ"/></label>
    <button class="h-11 px-5 rounded-lg bg-primary text-white text-sm font-bold">Filtrer</button>
</form>

<form id="validation-lot" method="POST" action="{{ route('validation.traiter') }}" class="bg-white rounded-xl border border-[#e7ebf3]">
    @csrf
    <div class="flex flex-wrap items-center gap-3 px-6 py-4 border-b border-[#e7ebf3]">
        @if(auth()->user()->role === 'administrateur')
            <p class="text-sm text-[#4c669a]">Consultation en lecture seule : le compte administrateur technique ne peut pas modifier les notes.</p>
        @else
            @if(auth()->user()->role === 'enseignant')
                <p class="w-full text-sm text-amber-700">Une note que vous avez saisie doit être validée par le chef de filière ou la Scolarité. Elle ne peut pas être validée par son auteur.</p>
            @endif
            <span class="text-sm font-bold">Action sur la sélection :</span>
            <button name="action" value="valider" class="h-9 px-4 rounded-lg bg-green-600 text-white text-sm font-bold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">done_all</span>Valider</button>
            <input name="motif" placeholder="Motif du rejet (obligatoire)" class="champ !h-9 w-56"/>
            <button name="action" value="rejeter" class="h-9 px-4 rounded-lg bg-red-600 text-white text-sm font-bold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">block</span>Rejeter</button>
            <button name="action" value="verrouiller" class="h-9 px-4 rounded-lg bg-primary text-white text-sm font-bold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">lock</span>Verrouiller</button>
        @endif
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-4 py-3"><input type="checkbox" onclick="document.querySelectorAll('.choix').forEach(c => c.checked = this.checked)" class="rounded border-[#cfd7e7]"/></th>
                <th class="px-4 py-3">Étudiant</th><th class="px-4 py-3">Module</th><th class="px-3 py-3 text-center">Devoir</th><th class="px-3 py-3 text-center">TP</th><th class="px-3 py-3 text-center">CC</th><th class="px-3 py-3 text-center">Examen</th><th class="px-3 py-3 text-center">Moyenne</th><th class="px-4 py-3">Statut &amp; Circuit</th><th class="px-4 py-3">Scan &amp; Actions</th></tr>
        </thead>
        <tbody>
        @forelse($notes as $n)
            @php
                $hist = $historiqueNotes->get($n->id, collect());
                $etapes = $n->feuille_note_id ? $validationsFeuilles->get($n->feuille_note_id, collect()) : collect();
                $rattrapageRequis = $n->session === 'normale' && ($n->moyenne === null || $n->moyenne < 10);
                $saisieParUtilisateur = (int) $n->saisi_par === (int) auth()->id();
            @endphp
            <tr class="border-t border-[#e7ebf3] align-top">
                <td class="px-4 py-3"><input type="checkbox" name="ids[]" value="{{ $n->id }}" @disabled($rattrapageRequis || $saisieParUtilisateur || auth()->user()->role === 'administrateur') class="choix rounded border-[#cfd7e7]"/></td>
                <td class="px-4 py-3"><p class="font-medium">{{ $n->etudiant?->nom_complet }}</p><p class="text-xs text-[#4c669a]">{{ $n->etudiant?->matricule }} · {{ ucfirst($n->session) }}</p></td>
                <td class="px-4 py-3">{{ $n->module?->code }}</td>
                @foreach(['note_devoir', 'note_tp', 'note_cc', 'note_examen'] as $c)
                    <td class="px-3 py-3 text-center">{{ $n->$c !== null ? number_format($n->$c, 2, ',', '') : '—' }}</td>
                @endforeach
                <td class="px-3 py-3 text-center font-bold {{ $n->moyenne < 10 ? 'text-red-600' : '' }}">{{ $n->moyenne !== null ? number_format($n->moyenne, 2, ',', '') : '—' }}</td>
                <td class="px-4 py-3">
                    <span class="px-2 py-1 rounded-full text-xs {{ \App\Models\Note::COULEURS[$n->statut] }}">{{ \App\Models\Note::STATUTS[$n->statut] }}</span>
                    @if($rattrapageRequis)
                        <p class="mt-1 text-xs font-semibold text-red-600">Rattrapage requis · validation normale impossible</p>
                    @endif
                    @if($saisieParUtilisateur && auth()->user()->role !== 'administrateur')
                        <p class="mt-1 text-xs font-semibold text-amber-700">Saisie par vous · validation par un autre responsable requise.</p>
                    @endif
                    @if($n->motif_rejet && $n->statut === 'rejete')<p class="text-xs text-red-600 mt-1">{{ $n->motif_rejet }}</p>@endif
                    @if($etapes->isNotEmpty())
                        <div class="mt-1.5 flex flex-col gap-0.5 text-[11px] text-[#4c669a]">
                            @foreach($etapes->take(3) as $v)
                                <span>
                                    {{ ['enseignant' => 'Enseignant', 'chef_filiere' => 'Chef filière', 'responsable_pedagogique' => 'Resp. péda'][$v->etape] ?? $v->etape }} :
                                    <b>{{ $v->decision }}</b> ({{ $v->prenom }} {{ $v->nom }})
                                    @if($v->signature_verifiee) <span class="text-green-700" title="Signature vérifiée">✓ Signé</span>@endif
                                </span>
                            @endforeach
                        </div>
                    @endif
                </td>
                <td class="px-4 py-3">
                    <div class="flex flex-col gap-1.5">
                        @if($n->feuille_note_id)
                            <a href="{{ route('importation.fichier', $n->feuille_note_id) }}" target="_blank" class="text-primary text-xs font-bold flex items-center gap-1"><span class="material-symbols-outlined text-[16px]">description</span> Scan</a>
                        @endif
                        @if(auth()->user()->role !== 'administrateur' && $n->statut !== 'verrouille')
                            <details class="text-xs">
                                <summary class="cursor-pointer text-primary font-bold">Rectifier</summary>
                                <div class="mt-2 p-2.5 rounded-lg bg-[#f8f9fc] border border-[#e7ebf3] flex flex-col gap-1.5 w-44">
                                    <label class="flex justify-between items-center gap-1">Dev <input form="rectifier-{{ $n->id }}" type="number" step="0.01" min="0" max="20" name="note_devoir" value="{{ $n->note_devoir }}" class="w-16 h-7 text-center rounded border-[#cfd7e7] text-xs"/></label>
                                    <label class="flex justify-between items-center gap-1">TP <input form="rectifier-{{ $n->id }}" type="number" step="0.01" min="0" max="20" name="note_tp" value="{{ $n->note_tp }}" class="w-16 h-7 text-center rounded border-[#cfd7e7] text-xs"/></label>
                                    <label class="flex justify-between items-center gap-1">CC <input form="rectifier-{{ $n->id }}" type="number" step="0.01" min="0" max="20" name="note_cc" value="{{ $n->note_cc }}" class="w-16 h-7 text-center rounded border-[#cfd7e7] text-xs"/></label>
                                    <label class="flex justify-between items-center gap-1">Exam <input form="rectifier-{{ $n->id }}" type="number" step="0.01" min="0" max="20" name="note_examen" value="{{ $n->note_examen }}" class="w-16 h-7 text-center rounded border-[#cfd7e7] text-xs"/></label>
                                    <button form="rectifier-{{ $n->id }}" class="h-7 rounded bg-primary text-white font-bold">Appliquer</button>
                                </div>
                            </details>
                        @endif
                        @if($hist->isNotEmpty())
                            <details class="text-xs">
                                <summary class="cursor-pointer text-[#4c669a] hover:text-primary font-medium">Historique ({{ $hist->count() }})</summary>
                                <ul class="mt-1.5 space-y-1 text-[11px] text-[#4c669a] max-w-60">
                                    @foreach($hist->take(5) as $h)
                                        <li class="p-1.5 rounded bg-[#f8f9fc] border border-[#e7ebf3]">
                                            <p class="font-bold text-[#0d121b]">{{ str_replace('_', ' ', $h->action) }}</p>
                                            <p>{{ $h->prenom }} {{ $h->nom }} · {{ \Carbon\Carbon::parse($h->created_at)->format('d/m H:i') }}</p>
                                            @if($h->motif)<p class="text-red-600">Motif : {{ $h->motif }}</p>@endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="10" class="px-5 py-8 text-center text-[#4c669a]">Aucune note pour ces critères.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</form>

{{-- Formulaires externes de rectification pour éviter l'imbrication de <form> --}}
@if(auth()->user()->role !== 'administrateur')
    @foreach($notes as $n)
        @if($n->statut !== 'verrouille')
            <form id="rectifier-{{ $n->id }}" method="POST" action="{{ route('validation.rectifier', $n) }}" class="hidden">
                @csrf @method('PATCH')
            </form>
        @endif
    @endforeach
@endif

<div>{{ $notes->links() }}</div>
@endsection
