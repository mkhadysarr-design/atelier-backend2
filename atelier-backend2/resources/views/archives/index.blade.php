@extends('layouts.app')
@section('titre', 'Archives, Sauvegardes & RGPD')
@section('contenu')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold tracking-tight">Stockage, Archivage Sécurisé &amp; RGPD</h1>
        <p class="text-[#4c669a] mt-1">Archives par année académique, sauvegardes chiffrées avec rétention et conformité protection des données.</p>
    </div>
    <form method="GET" class="flex items-center gap-2">
        <select name="annee_academique_id" onchange="this.form.submit()" class="champ !h-10">
            @foreach($annees as $a)<option value="{{ $a->id }}" @selected($anneeSelectionnee?->id === $a->id)>{{ $a->libelle }}{{ $a->archivee ? ' (Archivée)' : ($a->en_cours ? ' (En cours)' : '') }}</option>@endforeach
        </select>
    </form>
</div>

@if($statsAnnee)
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @foreach([
        ['groups', 'Étudiants archivés / inscrits', $statsAnnee['etudiants'], 'bg-blue-50 text-primary'],
        ['description', 'Feuilles chiffrées', $statsAnnee['feuilles'], 'bg-cyan-50 text-cyan-600'],
        ['task_alt', 'Notes validées', $statsAnnee['notes_validees'], 'bg-green-50 text-green-600'],
        ['lock', 'Notes verrouillées', $statsAnnee['notes_verrouillees'], 'bg-indigo-50 text-indigo-600'],
    ] as [$icone, $libelle, $val, $cls])
        <div class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex items-center gap-4">
            <div class="size-10 rounded-lg flex items-center justify-center {{ $cls }}"><span class="material-symbols-outlined">{{ $icone }}</span></div>
            <div><p class="text-xs text-[#4c669a]">{{ $libelle }}</p><p class="text-2xl font-bold">{{ $val }}</p></div>
        </div>
    @endforeach
</div>
@endif

{{-- Feuilles archivées pour l'année sélectionnée --}}
<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold">Feuilles numérisées — Année {{ $anneeSelectionnee?->libelle }}</div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-5 py-3">Fichier</th><th class="px-4 py-3">Module</th><th class="px-4 py-3">Session</th><th class="px-4 py-3">Statut</th><th class="px-5 py-3 text-right">Accès sécurisé</th></tr>
        </thead>
        <tbody>
        @forelse($feuilles as $f)
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-5 py-3 font-medium">{{ $f->nom_fichier }} @if($f->chiffre)<span class="text-xs text-green-700">🔒</span>@endif</td>
                <td class="px-4 py-3">{{ $f->module?->code }} — {{ $f->module?->intitule }}</td>
                <td class="px-4 py-3">{{ ucfirst($f->session) }}</td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs {{ \App\Models\Note::COULEURS[$f->statut] ?? '' }}">{{ \App\Models\Note::STATUTS[$f->statut] ?? $f->statut }}</span></td>
                <td class="px-5 py-3 text-right"><a href="{{ route('importation.fichier', $f) }}" target="_blank" class="text-primary font-bold text-xs hover:underline">Déchiffrer &amp; Ouvrir</a></td>
            </tr>
        @empty
            <tr><td colspan="5" class="px-5 py-8 text-center text-[#4c669a]">Aucun document archivé pour cette année.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($feuilles->hasPages())<div class="px-6 py-3 border-t border-[#e7ebf3]">{{ $feuilles->links() }}</div>@endif
</div>

@if(auth()->user()->role === 'administrateur')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">backup</span> Sauvegardes cryptées &amp; Rétention</h3>
        <p class="text-xs text-[#4c669a]">Sauvegarde complète chiffrée (AES-256 / Laravel Crypt) + commande planifiée quotidienne <code class="font-mono bg-[#f8f9fc] px-1">edusecure:backup</code>.</p>
        <form method="POST" action="{{ route('archives.sauvegardes.creer') }}">
            @csrf
            <button class="w-full h-10 rounded-lg bg-primary text-white text-sm font-bold">Lancer une sauvegarde chiffrée</button>
        </form>
        <form method="POST" action="{{ route('archives.retention') }}" class="pt-3 border-t border-[#e7ebf3] flex flex-col gap-2">
            @csrf
            <label class="text-xs font-medium">Politique de rétention (jours)</label>
            <div class="flex gap-2">
                <input type="number" name="retention_sauvegardes_jours" min="7" max="3650" value="{{ $retentionJours }}" class="champ !h-9 flex-1"/>
                <button class="h-9 px-4 rounded-lg border border-[#cfd7e7] text-xs font-bold hover:border-primary">Appliquer</button>
            </div>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
        <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold">Historique des sauvegardes chiffrées</div>
        <table class="w-full text-xs">
            <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
                <tr><th class="px-4 py-2.5">Fichier</th><th class="px-4 py-2.5">Type</th><th class="px-4 py-2.5">Taille</th><th class="px-4 py-2.5">Rétention</th><th class="px-4 py-2.5 text-right">Action</th></tr>
            </thead>
            <tbody>
            @forelse($sauvegardes as $s)
                <tr class="border-t border-[#e7ebf3]">
                    <td class="px-4 py-2.5 font-mono">{{ $s->nom_fichier }} 🔒</td>
                    <td class="px-4 py-2.5">{{ ucfirst($s->type) }}</td>
                    <td class="px-4 py-2.5">{{ number_format($s->taille / 1024, 1, ',', ' ') }} Ko</td>
                    <td class="px-4 py-2.5">{{ $s->retention_jusqu_a ? \Carbon\Carbon::parse($s->retention_jusqu_a)->format('d/m/Y') : '—' }}</td>
                    <td class="px-4 py-2.5 text-right"><a href="{{ route('archives.sauvegardes.telecharger', $s->id) }}" class="text-primary font-bold hover:underline">Déchiffrer (JSON)</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-6 text-center text-[#4c669a]">Aucune sauvegarde enregistrée.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

@if(in_array(auth()->user()->role, ['administrateur', 'scolarite'], true))
<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">policy</span> Conformité RGPD — Portabilité &amp; Droit à l'effacement</div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left"><tr><th class="px-5 py-3">Matricule</th><th class="px-4 py-3">Étudiant</th><th class="px-4 py-3">Niveau</th><th class="px-5 py-3 text-right">Actions RGPD</th></tr></thead>
        <tbody>
        @foreach($etudiantsRgpd as $et)
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-5 py-2.5 font-mono">{{ $et->matricule }}</td>
                <td class="px-4 py-2.5">{{ $et->nom_complet }}</td>
                <td class="px-4 py-2.5 text-xs text-[#4c669a]">{{ $et->niveau?->libelle }} ({{ $et->annee?->libelle }})</td>
                <td class="px-5 py-2.5">
                    <div class="flex justify-end gap-2">
                        <a href="{{ route('archives.rgpd.etudiant', $et) }}" class="px-2.5 py-1 rounded border border-[#cfd7e7] text-xs font-medium hover:border-primary">Exporter JSON</a>
                        <form method="POST" action="{{ route('archives.rgpd.anonymiser', $et) }}" onsubmit="return confirm('Anonymiser ce dossier étudiant conformément au RGPD ?')">
                            @csrf
                            <button class="px-2.5 py-1 rounded border border-red-200 bg-red-50 text-red-700 text-xs font-bold">Anonymiser</button>
                        </form>
                    </div>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
@endsection
