@extends('layouts.app')
@section('titre', 'Bulletins & Exports')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Exportation &amp; Rapports</h1>
    <p class="text-[#4c669a] mt-1">Générez les PV de délibération, bulletins de notes, fichiers Excel consolidés (.xlsx / CSV), listes et rapports statistiques. Seules les notes <b>validées</b> ou <b>verrouillées</b> sont incluses.</p>
</div>

<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
    {{-- Générateur unifié --}}
    <form method="GET" action="{{ route('exports.generer') }}" target="_blank" class="xl:col-span-5 bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">tune</span> Configurateur d'export</h3>

        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Type de document *</span>
            <select name="type" required class="champ">
                <option value="bulletin">Bulletin de notes</option>
                <option value="releve_notes">Relevé de notes</option>
                <option value="pv_deliberation">PV de délibération</option>
                <option value="rapport_statistique">Rapport statistique (taux de réussite &amp; distribution)</option>
                <option value="liste_etudiants">Liste officielle des étudiants</option>
                <option value="donnees_brutes">Données brutes consolidées</option>
            </select></label>

        <div class="grid grid-cols-2 gap-3">
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Format *</span>
                <select name="format" required class="champ">
                    <option value="pdf">PDF (Imprimable)</option>
                    <option value="xlsx">Excel (.xlsx)</option>
                    <option value="csv">CSV (Excel)</option>
                </select></label>
            <label class="flex flex-col gap-1"><span class="text-sm font-medium">Session</span>
                <select name="session" class="champ">
                    <option value="normale">Normale</option>
                    <option value="rattrapage">Rattrapage</option>
                </select></label>
        </div>

        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Semestre / Niveau *</span>
            <select name="semestre_id" required class="champ">
                @foreach($semestres as $s)<option value="{{ $s->id }}" @selected(request('semestre_id') == $s->id)>{{ $s->code }} — {{ $s->niveau->libelle }}</option>@endforeach
            </select></label>

        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Année académique</span>
            <select name="annee_academique_id" class="champ">
                @foreach($annees as $a)<option value="{{ $a->id }}" @selected($a->en_cours)>{{ $a->libelle }}{{ $a->en_cours ? ' (En cours)' : ($a->archivee ? ' (Archivée)' : '') }}</option>@endforeach
            </select></label>

        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Étudiant (optionnel, pour bulletin individuel)</span>
            <select name="etudiant_id" class="champ">
                <option value="">Toute la promotion</option>
                @foreach($etudiants as $e)<option value="{{ $e->id }}">{{ $e->nom_complet }} ({{ $e->matricule }})</option>@endforeach
            </select></label>

        <div>
            <p class="text-sm font-medium mb-2">Champs à inclure</p>
            <div class="grid grid-cols-2 gap-2 text-xs">
                @foreach($champsDisponibles as $cle => $libelle)
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="champs[]" value="{{ $cle }}" checked class="rounded border-[#cfd7e7] text-primary"/>
                        <span>{{ $libelle }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <button class="h-11 rounded-lg bg-primary text-white font-bold flex items-center justify-center gap-2">
            <span class="material-symbols-outlined">download</span> Générer l'export
        </button>
    </form>

    {{-- Raccourcis & Aperçu --}}
    <div class="xl:col-span-7 flex flex-col gap-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <form method="GET" action="{{ route('exports.bulletins') }}" target="_blank" class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex flex-col gap-3">
                <h3 class="font-bold flex items-center gap-2 text-sm"><span class="material-symbols-outlined text-primary">description</span> Bulletins de classe (PDF)</h3>
                <select name="semestre_id" required class="champ !h-9 text-xs">@foreach($semestres as $s)<option value="{{ $s->id }}">{{ $s->code }} — {{ $s->niveau->libelle }}</option>@endforeach</select>
                <button class="h-9 rounded-lg bg-primary text-white text-xs font-bold">Générer les bulletins</button>
            </form>

            <form method="GET" action="{{ route('exports.pv') }}" target="_blank" class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex flex-col gap-3">
                <h3 class="font-bold flex items-center gap-2 text-sm"><span class="material-symbols-outlined text-primary">gavel</span> PV de délibération (PDF)</h3>
                <select name="semestre_id" required class="champ !h-9 text-xs">@foreach($semestres as $s)<option value="{{ $s->id }}">{{ $s->code }} — {{ $s->niveau->libelle }}</option>@endforeach</select>
                <button class="h-9 rounded-lg bg-primary text-white text-xs font-bold">Générer le PV</button>
            </form>

            <form method="GET" action="{{ route('exports.xlsx') }}" class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex flex-col gap-3">
                <h3 class="font-bold flex items-center gap-2 text-sm"><span class="material-symbols-outlined text-green-600">table_view</span> Excel consolidé (.xlsx)</h3>
                <select name="semestre_id" required class="champ !h-9 text-xs">@foreach($semestres as $s)<option value="{{ $s->id }}">{{ $s->code }} — {{ $s->niveau->libelle }}</option>@endforeach</select>
                <button class="h-9 rounded-lg bg-green-600 text-white text-xs font-bold">Télécharger .xlsx</button>
            </form>

            <form method="GET" action="{{ route('exports.rapport') }}" target="_blank" class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex flex-col gap-3">
                <h3 class="font-bold flex items-center gap-2 text-sm"><span class="material-symbols-outlined text-purple-600">analytics</span> Rapport statistique (PDF)</h3>
                <select name="semestre_id" required class="champ !h-9 text-xs">@foreach($semestres as $s)<option value="{{ $s->id }}">{{ $s->code }} — {{ $s->niveau->libelle }}</option>@endforeach</select>
                <button class="h-9 rounded-lg bg-purple-600 text-white text-xs font-bold">Voir le rapport</button>
            </form>
        </div>

        @if($apercu)
        <div class="bg-white rounded-xl border border-[#e7ebf3] p-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-bold text-sm flex items-center gap-2"><span class="material-symbols-outlined text-primary">visibility</span> Aperçu dynamique — {{ $apercu['bulletin']['etudiant']->nom_complet }}</h3>
                <span class="text-xs px-2 py-0.5 rounded-full bg-blue-50 text-primary">{{ $apercu['semestre']->code }} · {{ $apercu['annee']?->libelle }}</span>
            </div>
            <table class="w-full text-xs">
                <thead class="bg-[#f8f9fc] text-[#4c669a] text-left"><tr><th class="px-3 py-2">Module</th><th class="px-3 py-2 text-center">Coef</th><th class="px-3 py-2 text-center">Moyenne</th></tr></thead>
                <tbody>
                @foreach($apercu['bulletin']['lignes'] as $l)
                    <tr class="border-t border-[#e7ebf3]">
                        <td class="px-3 py-1.5">{{ $l['module']->code }} — {{ $l['module']->intitule }}</td>
                        <td class="px-3 py-1.5 text-center">{{ $l['module']->coefficient }}</td>
                        <td class="px-3 py-1.5 text-center font-bold">{{ $l['moyenne'] !== null ? number_format($l['moyenne'], 2, ',', '') : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="mt-3 pt-3 border-t border-[#e7ebf3] flex flex-wrap justify-between text-xs">
                <span>Moyenne générale : <b>{{ $apercu['bulletin']['moyenne'] !== null ? number_format($apercu['bulletin']['moyenne'], 2, ',', '').'/20' : '—' }}</b></span>
                <span>Mention : <b>{{ $apercu['bulletin']['mention'] }}</b></span>
                <span>Crédits : <b>{{ $apercu['bulletin']['credits'] }}/{{ $apercu['bulletin']['credits_total'] }}</b></span>
                <span>Décision : <b>{{ $apercu['bulletin']['decision'] }}</b></span>
            </div>
        </div>
        @endif
    </div>
</div>

<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold">Historique des exports</div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left"><tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Session</th><th class="px-5 py-3">Format</th><th class="px-5 py-3">Par</th></tr></thead>
        <tbody>
        @php
            $libelles = [
                'bulletin' => 'Bulletin',
                'releve_notes' => 'Relevé de notes',
                'pv_deliberation' => 'PV de délibération',
                'liste_etudiants' => 'Liste étudiants',
                'rapport_statistique' => 'Rapport statistique',
                'donnees_brutes' => 'Données brutes',
            ];
        @endphp
        @forelse($historique as $h)
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-5 py-3">{{ \Carbon\Carbon::parse($h->created_at)->format('d/m/Y H:i') }}</td>
                <td class="px-5 py-3">{{ $libelles[$h->type] ?? $h->type }}</td>
                <td class="px-5 py-3">{{ ucfirst($h->session ?? 'normale') }}</td>
                <td class="px-5 py-3 uppercase font-mono">{{ $h->format }}</td>
                <td class="px-5 py-3">{{ $h->prenom }} {{ $h->nom }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="px-5 py-6 text-center text-[#4c669a]">Aucun export.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
