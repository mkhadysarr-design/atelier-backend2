@extends('layouts.app')
@section('titre', 'Assistant OCR & Correction')
@section('contenu')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <a href="{{ route('importation.index') }}" class="text-sm text-[#4c669a] hover:text-primary flex items-center gap-1">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span> Retour aux importations
        </a>
        <h1 class="text-3xl font-bold tracking-tight mt-2">Reconnaissance OCR &amp; Correction Assistée</h1>
        <p class="text-[#4c669a] mt-1">{{ $feuille->nom_fichier }} · {{ $feuille->module?->code }} — {{ $feuille->module?->intitule }} ({{ ucfirst($feuille->session) }})</p>
    </div>
    <a href="{{ route('importation.fichier', $feuille) }}" target="_blank" class="h-10 px-4 rounded-lg border border-[#cfd7e7] bg-white text-sm font-medium inline-flex items-center gap-2">
        <span class="material-symbols-outlined text-[18px]">open_in_new</span> Ouvrir le scan original
    </a>
</div>

<div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
    {{-- Aperçu scan + texte OCR --}}
    <div class="xl:col-span-5 flex flex-col gap-6">
        <div class="bg-white rounded-xl border border-[#e7ebf3] overflow-hidden">
            <div class="px-5 py-3 border-b border-[#e7ebf3] font-bold text-sm flex items-center justify-between">
                <span>Document numérisé (déchiffré)</span>
                <span class="text-xs text-[#4c669a] uppercase">{{ $feuille->type_fichier }}</span>
            </div>
            <div class="bg-[#f8f9fc] p-2">
                @if($feuille->type_fichier === 'pdf')
                    <iframe src="{{ route('importation.fichier', $feuille) }}" class="w-full h-80 rounded border border-[#e7ebf3]"></iframe>
                @else
                    <img src="{{ route('importation.fichier', $feuille) }}" alt="{{ $feuille->nom_fichier }}" class="w-full max-h-80 object-contain rounded"/>
                @endif
            </div>
        </div>

        @if($peutEditer)
        <form method="POST" action="{{ route('importation.ocr.analyser', $feuille) }}" class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex flex-col gap-3">
            @csrf
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-sm">Texte OCR extrait (modifiable)</h3>
                <span class="text-xs text-[#4c669a]">Format : Matricule ; Nom ; Devoir ; TP ; CC ; Examen</span>
            </div>
            <textarea name="texte_ocr" rows="8" placeholder="Laissez vide pour lancer l'extraction automatique depuis le fichier, ou collez/corrigez le texte OCR ici..." class="w-full rounded-lg border-[#cfd7e7] bg-[#f8f9fc] text-xs font-mono">{{ old('texte_ocr', $feuille->texte_ocr) }}</textarea>
            <button class="h-10 rounded-lg bg-primary text-white text-sm font-bold flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-[18px]">auto_awesome</span> Extraire / Ré-analyser les champs
            </button>
        </form>
        @endif
    </div>

    {{-- Grille structurée détectée et correction manuelle assistée --}}
    <div class="xl:col-span-7">
        @php
            $lignesOcr = $feuille->donnees_ocr['lignes'] ?? [];
            $resume = $feuille->donnees_ocr['resume'] ?? ['total' => 0, 'reconnus' => 0, 'a_verifier' => 0];
        @endphp
        <div class="bg-white rounded-xl border border-[#e7ebf3]">
            <div class="px-6 py-4 border-b border-[#e7ebf3] flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold">Feuille numérique structurée</h3>
                    <p class="text-xs text-[#4c669a]">
                        {{ $resume['total'] }} ligne(s) détectée(s) ·
                        <span class="text-green-700 font-medium">{{ $resume['reconnus'] }} reconnue(s)</span> ·
                        <span class="text-amber-700 font-medium">{{ $resume['a_verifier'] }} à vérifier</span>
                    </p>
                </div>
            </div>

            @if(empty($lignesOcr))
                <div class="p-8 text-center text-sm text-[#4c669a]">
                    Aucune ligne extraite pour le moment. Cliquez sur <b>Extraire / Ré-analyser les champs</b> pour lancer la détection automatique, ou saisissez directement dans <a href="{{ route('notes.index', ['module_id' => $feuille->module_id, 'feuille' => $feuille->id]) }}" class="text-primary font-bold underline">Saisie des notes</a>.
                </div>
            @else
                <form method="POST" action="{{ route('importation.ocr.appliquer', $feuille) }}">
                    @csrf
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
                                <tr>
                                    <th class="px-3 py-2.5">Lu (OCR)</th>
                                    <th class="px-3 py-2.5">Étudiant associé</th>
                                    <th class="px-2 py-2.5 text-center">Devoir</th>
                                    <th class="px-2 py-2.5 text-center">TP</th>
                                    <th class="px-2 py-2.5 text-center">CC</th>
                                    <th class="px-2 py-2.5 text-center">Examen</th>
                                    <th class="px-2 py-2.5 text-center">Moy. calc.</th>
                                    <th class="px-3 py-2.5">Contrôle</th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($lignesOcr as $idx => $ligne)
                                <tr class="border-t border-[#e7ebf3] {{ $ligne['statut'] === 'a_verifier' ? 'bg-amber-50/40' : '' }}">
                                    <td class="px-3 py-2">
                                        <p class="font-mono font-bold">{{ $ligne['matricule_detecte'] ?? '—' }}</p>
                                        <p class="text-[#4c669a]">{{ $ligne['nom_detecte'] ?? '—' }}</p>
                                    </td>
                                    <td class="px-3 py-2">
                                        <select name="lignes[{{ $idx }}][etudiant_id]" class="champ !h-8 text-xs w-44" @disabled(! $peutEditer)>
                                            <option value="">— Ignorer —</option>
                                            @foreach($etudiants as $e)
                                                <option value="{{ $e->id }}" @selected(($ligne['etudiant_id'] ?? null) == $e->id)>{{ $e->matricule }} — {{ $e->nom_complet }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    @foreach(['devoir', 'tp', 'cc', 'examen'] as $c)
                                        <td class="px-1.5 py-2 text-center">
                                            <input type="number" step="0.01" min="0" max="20" name="lignes[{{ $idx }}][{{ $c }}]" value="{{ $ligne[$c] }}" @disabled(! $peutEditer) class="w-16 h-8 text-center rounded border-[#cfd7e7] text-xs"/>
                                        </td>
                                    @endforeach
                                    <td class="px-2 py-2 text-center font-bold">{{ $ligne['moyenne_calculee'] !== null ? number_format($ligne['moyenne_calculee'], 2, ',', '') : '—' }}</td>
                                    <td class="px-3 py-2">
                                        @if(empty($ligne['anomalies']))
                                            <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700 font-medium">OK</span>
                                        @else
                                            <ul class="text-amber-700 list-disc pl-3">
                                                @foreach($ligne['anomalies'] as $anom)
                                                    <li>{{ $anom }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($peutEditer)
                        <div class="flex flex-wrap justify-end gap-3 px-6 py-4 border-t border-[#e7ebf3] bg-[#f8f9fc] rounded-b-xl">
                            <button name="action" value="brouillon" class="h-10 px-4 rounded-lg border border-[#cfd7e7] bg-white text-sm font-medium">Convertir en brouillon</button>
                            <button name="action" value="soumettre" class="h-10 px-4 rounded-lg bg-primary text-white text-sm font-bold">Convertir et soumettre</button>
                        </div>
                    @endif
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
