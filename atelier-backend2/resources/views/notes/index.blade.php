@extends('layouts.app')
@section('titre', 'Saisie des Notes')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Saisie des notes</h1>
    <p class="text-[#4c669a] mt-1">Moyenne = 40 % contrôle continu (moyenne devoir, TP, CC) + 60 % examen. Calculée automatiquement.</p>
</div>

<section class="bg-white rounded-xl border border-[#e7ebf3] p-4" aria-labelledby="choix-modules">
    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
            <h2 id="choix-modules" class="font-bold">Choisir un module</h2>
            <p class="text-xs text-[#4c669a]">{{ $modules->count() }} module(s) disponible(s) — cliquez pour ouvrir la saisie.</p>
        </div>
        @if($modules->count() > 3)
            <label class="flex flex-col gap-1 w-full sm:w-64">
                <span class="text-xs font-medium text-[#4c669a]">Recherche rapide</span>
                <input id="module-search" type="search" class="champ" placeholder="Code ou nom du module" autocomplete="off"/>
            </label>
        @endif
    </div>
    @if($modules->isNotEmpty())
        <div id="module-choice-list" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach($modules as $m)
                @php $moduleSelectionne = $module?->id === $m->id; @endphp
                <a href="{{ route('notes.index', ['module_id' => $m->id, 'session' => $session]) }}"
                   data-module-choice="{{ strtolower($m->code.' '.$m->intitule.' '.$m->semestre?->niveau?->code.' '.$m->semestre?->code) }}"
                   aria-current="{{ $moduleSelectionne ? 'page' : 'false' }}"
                   class="rounded-xl border p-4 transition hover:border-primary hover:bg-blue-50 {{ $moduleSelectionne ? 'border-primary bg-blue-50 ring-1 ring-primary' : 'border-[#e7ebf3] bg-white' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-primary">{{ $m->code }}</span>
                        @if($moduleSelectionne)
                            <span class="rounded-full bg-primary px-2 py-0.5 text-[11px] font-bold text-white">Sélectionné</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm font-medium text-[#0d121b]">{{ $m->intitule }}</p>
                    <p class="mt-2 text-xs text-[#4c669a]">{{ $m->semestre?->niveau?->code }} · {{ $m->semestre?->code }}</p>
                </a>
            @endforeach
        </div>
        <p id="module-search-empty" hidden class="py-4 text-center text-sm text-[#4c669a]">Aucun module ne correspond à cette recherche.</p>
    @else
        <p class="py-4 text-sm text-[#4c669a]">Aucun module actif ne vous est attribué.</p>
    @endif
</section>

<nav class="flex flex-wrap items-center gap-2" aria-label="Session de notes">
    <span class="mr-2 text-sm font-medium text-[#4c669a]">Session :</span>
    <a href="{{ route('notes.index', array_filter(['module_id' => $module?->id, 'session' => 'normale'])) }}"
       @class(['rounded-lg px-4 py-2 text-sm font-bold', 'bg-primary text-white' => $session === 'normale', 'border border-[#cfd7e7] bg-white text-[#4c669a]' => $session !== 'normale'])>
        Normale
    </a>
    <a href="{{ route('notes.index', array_filter(['module_id' => $module?->id, 'session' => 'rattrapage'])) }}"
       @class(['rounded-lg px-4 py-2 text-sm font-bold', 'bg-primary text-white' => $session === 'rattrapage', 'border border-[#cfd7e7] bg-white text-[#4c669a]' => $session !== 'rattrapage'])>
        Rattrapage
    </a>
</nav>

@if($module)
@php $peutSaisir = in_array(auth()->user()->role, ['enseignant', 'scolarite'], true); @endphp
<form method="POST" action="{{ route('notes.store') }}" class="bg-white rounded-xl border border-[#e7ebf3]" @unless($peutSaisir) onsubmit="return false" @endunless>
    @csrf
    <input type="hidden" name="module_id" value="{{ $module->id }}"/>
    <input type="hidden" name="session" value="{{ $session }}"/>
    <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-b border-[#e7ebf3]">
        <div>
            <h3 class="font-bold">{{ $module->code }} — {{ $module->intitule }}</h3>
            <p class="text-xs text-[#4c669a]">{{ $module->semestre->niveau->libelle }} · {{ $module->semestre->libelle }} · coef. {{ $module->coefficient }} · {{ $lignes->count() }} étudiant(s)</p>
        </div>
        <label class="flex flex-wrap items-center gap-2 text-sm">Feuille scannée :
            <select name="feuille_note_id" class="champ !h-9">
                <option value="">Aucune</option>
                @foreach($feuilles as $f)
                    <option value="{{ $f->id }}" @selected(($feuilleActive?->id ?? request('feuille')) == $f->id)>{{ $f->nom_fichier }}</option>
                @endforeach
            </select>
            @if($feuilleActive)
                <a href="{{ route('importation.fichier', $feuilleActive) }}" target="_blank" class="text-primary text-sm flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">visibility</span>Voir</a>
                <a href="{{ route('importation.ocr.assistant', $feuilleActive) }}" class="text-primary text-sm flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">document_scanner</span>OCR</a>
                @if(!empty($feuilleActive->donnees_ocr['lignes']))
                    <a href="{{ route('notes.index', ['module_id' => $module->id, 'session' => $session, 'feuille' => $feuilleActive->id, 'prefill_ocr' => 1]) }}" class="px-2.5 py-1 rounded bg-blue-50 text-primary text-xs font-bold">Pré-remplir depuis OCR</a>
                @endif
            @endif
        </label>
    </div>
    @if($feuilleActive)
    <details class="border-b border-[#e7ebf3] bg-[#f8f9fc] px-6 py-3">
        <summary class="cursor-pointer text-xs font-bold text-primary">Aperçu intégré du scan ({{ $feuilleActive->nom_fichier }})</summary>
        <div class="mt-3">
            @if($feuilleActive->type_fichier === 'pdf')
                <iframe src="{{ route('importation.fichier', $feuilleActive) }}" class="w-full h-72 rounded border border-[#e7ebf3] bg-white"></iframe>
            @else
                <img src="{{ route('importation.fichier', $feuilleActive) }}" alt="{{ $feuilleActive->nom_fichier }}" class="max-h-72 mx-auto rounded border border-[#e7ebf3]"/>
            @endif
        </div>
    </details>
    @endif
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-4 py-3">Étudiant</th><th class="px-4 py-3">Matricule</th><th class="px-2 py-3 text-center">Devoir</th><th class="px-2 py-3 text-center">TP</th><th class="px-2 py-3 text-center">CC</th><th class="px-2 py-3 text-center">Examen</th><th class="px-4 py-3 text-center">Moyenne</th><th class="px-4 py-3">Statut</th><th class="px-4 py-3">Action</th></tr>
        </thead>
        <tbody>
        @forelse($lignes as $ligne)
            @php
                $e = $ligne['etudiant'];
                $n = $ligne['note'];
                $ocr = request()->boolean('prefill_ocr') ? ($ligne['ocr'] ?? null) : null;
                $bloque = ! $peutSaisir || ($n && ! $n->modifiable());
            @endphp
            <tr class="border-t border-[#e7ebf3] {{ $bloque ? 'bg-[#f8f9fc]' : '' }}">
                <td class="px-4 py-2 font-medium">{{ $e->nom_complet }}</td>
                <td class="px-4 py-2 font-mono text-[#4c669a]">{{ $e->matricule }}</td>
                @foreach(['devoir', 'tp', 'cc', 'examen'] as $champ)
                    <td class="px-2 py-2 text-center">
                        <input type="number" step="0.01" min="0" max="20" name="notes[{{ $e->id }}][{{ $champ }}]"
                               value="{{ old("notes.{$e->id}.{$champ}", $n?->{'note_'.$champ} ?? ($ocr[$champ] ?? null)) }}" @disabled($bloque)
                               class="w-20 h-9 text-center rounded-lg border-[#cfd7e7] text-sm disabled:bg-gray-100"/>
                    </td>
                @endforeach
                <td class="px-4 py-2 text-center font-bold {{ $n?->moyenne !== null && $n->moyenne < 10 ? 'text-red-600' : '' }}">{{ $n?->moyenne !== null ? number_format($n->moyenne, 2, ',', ' ') : '—' }}</td>
                <td class="px-4 py-2">
                    @if($n)
                        <span class="px-2 py-1 rounded-full text-xs {{ \App\Models\Note::COULEURS[$n->statut] }}">{{ \App\Models\Note::STATUTS[$n->statut] }}</span>
                        @if($n->statut === 'rejete' && $n->motif_rejet)<p class="text-xs text-red-600 mt-1">{{ $n->motif_rejet }}</p>@endif
                        @if($session === 'normale' && $n->moyenne !== null && $n->moyenne < 10)
                            <p class="text-xs text-red-600 mt-1">Rattrapage requis</p>
                        @endif
                    @else
                        <span class="text-xs text-[#4c669a]">Non saisie</span>
                    @endif
                </td>
                <td class="px-4 py-2">
                    @if($n?->modifiable())
                        <button type="submit" name="delete_note_id" value="{{ $n->id }}"
                                onclick="return confirm('Supprimer cette note en brouillon ou rejetée ?')"
                                class="text-xs font-bold text-red-600 hover:text-red-800">
                            Supprimer
                        </button>
                    @elseif($n)
                        <span class="text-xs text-[#4c669a]">Non modifiable</span>
                    @else
                        <span class="text-xs text-[#4c669a]">—</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="px-5 py-8 text-center text-[#4c669a]">Aucun étudiant inscrit à ce module pour cette année académique.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($peutSaisir)
        <div class="flex flex-wrap justify-end gap-3 px-6 py-4 border-t border-[#e7ebf3] bg-[#f8f9fc] rounded-b-xl">
            <button name="action" value="brouillon" class="h-10 px-5 rounded-lg border border-[#cfd7e7] bg-white text-sm font-medium flex items-center gap-2"><span class="material-symbols-outlined text-[20px]">save</span> Enregistrer en brouillon</button>
            <button name="action" value="soumettre" onclick="return confirm('Soumettre ces notes à validation ? Elles ne pourront plus être modifiées.')" class="h-10 px-5 rounded-lg bg-primary text-white text-sm font-bold flex items-center gap-2"><span class="material-symbols-outlined text-[20px]">send</span> Soumettre à validation</button>
        </div>
    @else
        <p class="px-6 py-4 border-t border-[#e7ebf3] text-sm text-[#4c669a]">Consultation en lecture seule.</p>
    @endif
</form>
@endif
@if($modules->count() > 3)
<script>
    const moduleSearch = document.getElementById('module-search');
    const moduleCards = document.querySelectorAll('[data-module-choice]');
    const emptySearch = document.getElementById('module-search-empty');

    moduleSearch.addEventListener('input', () => {
        const recherche = moduleSearch.value.trim().toLocaleLowerCase();
        let visibles = 0;
        moduleCards.forEach((carte) => {
            const correspond = carte.dataset.moduleChoice.includes(recherche);
            carte.hidden = !correspond;
            if (correspond) visibles++;
        });
        emptySearch.hidden = visibles > 0;
    });
</script>
@endif
@endsection
