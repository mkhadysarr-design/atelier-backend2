@extends('layouts.app')
@section('titre', 'Tableau de Bord')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Bonjour, {{ auth()->user()->prenom }}</h1>
    <p class="text-[#4c669a] mt-1">Voici l'état de la plateforme aujourd'hui.</p>
</div>

<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
    @foreach([
        ['groups', 'Étudiants', $stats['etudiants'], 'bg-blue-50 text-primary'],
        ['description', 'Feuilles numérisées', $stats['feuilles'], 'bg-cyan-50 text-cyan-600'],
        ['lock', 'Modules clôturés', $stats['modules_clotures'].' / '.$stats['modules'], 'bg-indigo-50 text-indigo-600'],
        ['pending_actions', 'Notes à valider', $stats['en_attente'], 'bg-amber-50 text-amber-600'],
        ['task_alt', 'Notes validées', $stats['validees'], 'bg-green-50 text-green-600'],
        ['report_problem', 'Erreurs signalées', $stats['erreurs_signalees'], 'bg-red-50 text-red-600'],
    ] as [$icone, $libelle, $valeur, $couleur])
        <div class="bg-white rounded-xl border border-[#e7ebf3] p-5 flex flex-col gap-3">
            <div class="size-10 rounded-lg flex items-center justify-center {{ $couleur }}">
                <span class="material-symbols-outlined">{{ $icone }}</span>
            </div>
            <div>
                <p class="text-sm text-[#4c669a]">{{ $libelle }}</p>
                <p class="text-2xl font-bold">{{ $valeur }}</p>
            </div>
        </div>
    @endforeach
</div>

{{-- Suivi temps réel des validations --}}
@php $totalNotes = max(1, array_sum($suiviValidations)); @endphp
<div class="bg-white rounded-xl border border-[#e7ebf3] p-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <div>
            <h3 class="font-bold">Suivi temps réel des validations</h3>
            <p class="text-xs text-[#4c669a]">Progression du workflow Brouillon → Soumis → Validé → Verrouillé ({{ array_sum($suiviValidations) }} note(s))</p>
        </div>
        <a href="{{ route('validation.index') }}" class="text-sm font-medium text-primary hover:underline">Ouvrir la validation →</a>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        @foreach([
            ['brouillon', 'Brouillon', 'bg-gray-500'],
            ['soumis', 'Soumis', 'bg-amber-500'],
            ['valide', 'Validé', 'bg-green-600'],
            ['rejete', 'Rejeté', 'bg-red-600'],
            ['verrouille', 'Verrouillé', 'bg-primary'],
        ] as [$cle, $label, $barre])
            @php $nb = $suiviValidations[$cle] ?? 0; $pct = round($nb / $totalNotes * 100); @endphp
            <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e7ebf3]">
                <div class="flex items-center justify-between text-xs mb-1.5">
                    <span class="font-medium text-[#4c669a]">{{ $label }}</span>
                    <span class="font-bold">{{ $nb }} ({{ $pct }}%)</span>
                </div>
                <div class="w-full h-1.5 bg-[#e7ebf3] rounded-full overflow-hidden">
                    <div class="h-1.5 {{ $barre }} rounded-full" style="width: {{ $pct }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <div class="xl:col-span-2 flex flex-col gap-6">
        <div class="bg-white rounded-xl border border-[#e7ebf3] p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold">Répartition des moyennes</h3>
                <form method="GET">
                    <select name="periode" onchange="this.form.submit()" class="champ !h-9 text-xs">
                        <option value="annee" @selected($periode === 'annee')>Année en cours</option>
                        <option value="historique" @selected($periode === 'historique')>Toutes les années</option>
                    </select>
                </form>
            </div>
            @php $max = max(1, max($repartition)); @endphp
            <div class="flex items-end gap-4 h-48">
                @foreach($repartition as $tranche => $nb)
                    <div class="flex-1 flex flex-col items-center gap-2 h-full justify-end">
                        <span class="text-xs font-bold">{{ $nb }}</span>
                        <div class="w-full rounded-t-md {{ in_array($tranche, ['0-8', '8-10']) ? 'bg-red-400' : 'bg-primary' }}"
                             style="height: {{ max(4, $nb / $max * 100) }}%"></div>
                        <span class="text-xs text-[#4c669a]">{{ $tranche }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-xl border border-[#e7ebf3] overflow-hidden">
            <div class="px-6 py-4 border-b border-[#e7ebf3] flex items-center justify-between">
                <span class="font-bold">Activités récentes</span>
                @if(auth()->user()->role === 'administrateur')
                    <a href="{{ route('journal.index') }}" class="text-sm font-medium text-primary hover:underline">Tout voir</a>
                @endif
            </div>
            <table class="w-full text-sm">
                <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
                    <tr><th class="px-6 py-3">Date</th><th class="px-6 py-3">Utilisateur</th><th class="px-6 py-3">Action</th><th class="px-6 py-3">Élément</th></tr>
                </thead>
                <tbody>
                    @forelse($activites as $a)
                        <tr class="border-t border-[#e7ebf3]">
                            <td class="px-6 py-3 text-[#4c669a]">{{ \Carbon\Carbon::parse($a->created_at)->format('d/m/Y H:i') }}</td>
                            <td class="px-6 py-3">{{ $a->prenom }} {{ $a->nom }}</td>
                            <td class="px-6 py-3">{{ str_replace('_', ' ', ucfirst($a->action)) }}</td>
                            <td class="px-6 py-3 text-[#4c669a]">{{ $a->cible_type }} {{ $a->cible_id ? '#'.$a->cible_id : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-6 py-6 text-center text-[#4c669a]">Aucune activité.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-3">
            <h3 class="font-bold">Actions rapides</h3>
            @if(in_array(auth()->user()->role, ['enseignant', 'scolarite'], true))
                <a href="{{ route('importation.index') }}" class="flex items-center p-4 bg-primary text-white rounded-xl shadow-sm hover:bg-blue-700 transition">
                    <div class="bg-white/20 p-2.5 rounded-lg mr-3"><span class="material-symbols-outlined">add_a_photo</span></div>
                    <div><p class="font-bold">Nouveau Scan / Upload PDF</p><p class="text-xs text-blue-100">Importer et analyser par OCR</p></div>
                    <span class="material-symbols-outlined ml-auto">arrow_forward</span>
                </a>
            @endif
            <a href="{{ route('notes.index') }}" class="flex items-center p-4 bg-white border border-[#e7ebf3] rounded-xl hover:border-primary/50 transition">
                <div class="bg-blue-50 text-primary p-2.5 rounded-lg mr-3"><span class="material-symbols-outlined">edit_note</span></div>
                <div><p class="font-bold text-sm">Saisie des Notes</p><p class="text-xs text-[#4c669a]">Saisir ou consulter les notes</p></div>
            </a>
            @if(in_array(auth()->user()->role, ['administrateur', 'scolarite', 'chef_filiere'], true))
                <a href="{{ route('scolarite.index') }}" class="flex items-center p-4 bg-white border border-[#e7ebf3] rounded-xl hover:border-primary/50 transition">
                    <div class="bg-indigo-50 text-indigo-600 p-2.5 rounded-lg mr-3"><span class="material-symbols-outlined">domain</span></div>
                    <div><p class="font-bold text-sm">Portail Scolarité</p><p class="text-xs text-[#4c669a]">Contrôle par filière et modules non clôturés</p></div>
                </a>
                <a href="{{ route('exports.index') }}" class="flex items-center p-4 bg-white border border-[#e7ebf3] rounded-xl hover:border-primary/50 transition">
                    <div class="bg-purple-50 text-purple-600 p-2.5 rounded-lg mr-3"><span class="material-symbols-outlined">assessment</span></div>
                    <div><p class="font-bold text-sm">Générer Rapport</p><p class="text-xs text-[#4c669a]">Bulletins, PV, Excel et statistiques</p></div>
                </a>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-[#e7ebf3] p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-orange-500">notifications_active</span> Alertes</h3>
                <span class="text-xs bg-orange-100 text-orange-700 px-2 py-0.5 rounded-full font-bold">{{ count($alertes) }}</span>
            </div>
            <div class="flex flex-col gap-3">
                @forelse(array_slice($alertes, 0, 5) as $al)
                    <div class="flex gap-3 p-3 rounded-lg {{ $al['type'] === 'error' ? 'bg-red-50' : 'bg-amber-50' }}">
                        <span class="material-symbols-outlined {{ $al['type'] === 'error' ? 'text-red-500' : 'text-amber-500' }}">{{ $al['type'] === 'error' ? 'error' : 'warning' }}</span>
                        <div>
                            <p class="text-sm font-bold">{{ $al['titre'] }}</p>
                            <p class="text-xs text-[#4c669a]">{{ $al['message'] }}</p>
                            <a href="{{ $al['lien'] }}" class="text-xs font-bold text-primary hover:underline mt-1 inline-block">Voir détails</a>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-[#4c669a]">Aucune alerte.</p>
                @endforelse
            </div>
        </div>

        <div class="p-5 rounded-xl bg-gradient-to-br from-primary to-blue-700 text-white shadow-sm">
            <div class="flex items-center justify-between mb-2">
                <span class="font-bold text-sm">Stockage Sécurisé</span>
                <span class="material-symbols-outlined text-[20px]">lock</span>
            </div>
            <div class="w-full bg-white/20 rounded-full h-1.5 mb-2">
                <div class="bg-white h-1.5 rounded-full" style="width: {{ $stockage['pourcentage'] }}%"></div>
            </div>
            <p class="text-xs text-white/90">{{ $stockage['libelle'] }} utilisés · Documents chiffrés de bout en bout</p>
        </div>
    </div>
</div>
@endsection
