@extends('layouts.app')
@section('titre', 'Importation et Numérisation')
@section('contenu')
<div>
    <h1 class="text-3xl font-bold tracking-tight">Nouvelle Importation &amp; OCR Intelligent</h1>
    <p class="text-[#4c669a] mt-1">Importez depuis un scanner, une photo mobile ou un PDF. Les fichiers sont chiffrés et analysés automatiquement.</p>
</div>

@if(in_array(auth()->user()->role, ['enseignant', 'scolarite'], true))
<form method="POST" action="{{ route('importation.store') }}" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    @csrf
    <div class="lg:col-span-2 bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        <div class="flex items-center justify-between">
            <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">cloud_upload</span> Documents source</h3>
            <span class="px-2.5 py-1 rounded-full bg-blue-50 text-primary text-xs font-bold">OCR Auto + Chiffrement</span>
        </div>
        <label class="flex flex-col items-center justify-center gap-2 border-2 border-dashed border-[#cfd7e7] rounded-xl p-10 bg-[#f8f9fc] cursor-pointer hover:border-primary">
            <span class="material-symbols-outlined text-5xl text-primary">upload_file</span>
            <span class="font-bold">Cliquez pour choisir les fichiers ou capturer</span>
            <span class="text-xs text-[#4c669a]">PDF, JPG, PNG — 25 Mo max par fichier</span>
            <input id="input-fichiers" type="file" name="fichiers[]" multiple accept=".pdf,.jpg,.jpeg,.png" required class="text-sm mt-2"/>
        </label>
    </div>
    <div class="bg-white rounded-xl border border-[#e7ebf3] p-6 flex flex-col gap-4">
        <h3 class="font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">tune</span> Catégorisation</h3>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Mode de capture *</span>
            <select name="source" class="champ" onchange="const inp = document.getElementById('input-fichiers'); if (this.value === 'mobile') { inp.setAttribute('capture', 'environment'); inp.setAttribute('accept', 'image/*'); } else { inp.removeAttribute('capture'); inp.setAttribute('accept', '.pdf,.jpg,.jpeg,.png'); }">
                <option value="upload" @selected(old('source') === 'upload')>Téléchargement PDF / Fichier</option>
                <option value="scanner" @selected(old('source') === 'scanner')>Numérisation Scanner</option>
                <option value="mobile" @selected(old('source') === 'mobile')>Photo App Mobile (Caméra)</option>
            </select></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Module *</span>
            <select name="module_id" required class="champ">
                <option value="">Choisir un module</option>
                @foreach($modules as $m)
                    <option value="{{ $m->id }}" @selected(old('module_id') == $m->id)>{{ $m->code }} — {{ $m->intitule }} ({{ $m->semestre?->niveau?->code }} {{ $m->semestre?->code }})</option>
                @endforeach
            </select></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Session *</span>
            <select name="session" class="champ"><option value="normale">Normale</option><option value="rattrapage">Rattrapage</option></select></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">Date de l'examen</span>
            <input type="date" name="date_examen" value="{{ old('date_examen') }}" class="champ"/></label>
        <button class="h-11 rounded-lg bg-primary text-white font-bold flex items-center justify-center gap-2">
            <span class="material-symbols-outlined">document_scanner</span> Importer et analyser
        </button>
    </div>
</form>
@else
<div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">Consultation en lecture seule : seuls les enseignants responsables et la scolarité peuvent déposer ou corriger des scans.</div>
@endif

<form method="GET" class="bg-white rounded-xl border border-[#e7ebf3] p-4 flex flex-wrap gap-3 items-end">
    <label class="flex flex-col gap-1 flex-1 min-w-48"><span class="text-xs font-medium text-[#4c669a]">Recherche</span>
        <input name="recherche" value="{{ request('recherche') }}" placeholder="Nom du fichier ou module..." class="champ"/></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Statut workflow</span>
        <select name="statut" class="champ">
            <option value="">Tous</option>
            @foreach(['brouillon' => 'Brouillon', 'soumis' => 'Soumis', 'valide' => 'Validé', 'verrouille' => 'Verrouillé'] as $k => $v)
                <option value="{{ $k }}" @selected(request('statut') === $k)>{{ $v }}</option>
            @endforeach
        </select></label>
    <label class="flex flex-col gap-1"><span class="text-xs font-medium text-[#4c669a]">Statut OCR</span>
        <select name="statut_ocr" class="champ">
            <option value="">Tous</option>
            @foreach(['en_attente' => 'En attente', 'termine' => 'Terminé', 'erreur' => 'Erreur'] as $k => $v)
                <option value="{{ $k }}" @selected(request('statut_ocr') === $k)>{{ $v }}</option>
            @endforeach
        </select></label>
    <button class="h-11 px-5 rounded-lg bg-primary text-white text-sm font-bold">Filtrer</button>
</form>

<div class="bg-white rounded-xl border border-[#e7ebf3] overflow-x-auto">
    <div class="px-6 py-4 border-b border-[#e7ebf3] font-bold">Feuilles importées</div>
    <table class="w-full text-sm">
        <thead class="bg-[#f8f9fc] text-[#4c669a] text-left">
            <tr><th class="px-5 py-3">Fichier</th><th class="px-5 py-3">Module</th><th class="px-5 py-3">Source / Session</th><th class="px-5 py-3">OCR</th><th class="px-5 py-3">Déposé par</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3 text-right">Actions</th></tr>
        </thead>
        <tbody>
        @forelse($feuilles as $f)
            @php
                $ocrCouleur = match($f->statut_ocr) {
                    'termine' => 'bg-green-100 text-green-700',
                    'erreur' => 'bg-red-100 text-red-700',
                    default => 'bg-amber-100 text-amber-700',
                };
                $ocrLibelle = ['en_attente' => 'En attente', 'en_cours' => 'En cours', 'termine' => 'OCR prêt', 'erreur' => 'Erreur'][$f->statut_ocr] ?? $f->statut_ocr;
            @endphp
            <tr class="border-t border-[#e7ebf3]">
                <td class="px-5 py-3"><div class="flex items-center gap-2"><span class="material-symbols-outlined {{ $f->type_fichier === 'pdf' ? 'text-red-500' : 'text-primary' }}">{{ $f->type_fichier === 'pdf' ? 'picture_as_pdf' : 'image' }}</span><div><p class="font-medium">{{ $f->nom_fichier }}</p><p class="text-xs text-[#4c669a]">{{ number_format(($f->taille ?? 0) / 1048576, 2, ',', ' ') }} Mo · {{ $f->created_at->format('d/m/Y H:i') }}</p></div></div></td>
                <td class="px-5 py-3">{{ $f->module?->code }}</td>
                <td class="px-5 py-3">{{ ucfirst($f->source) }} · {{ ucfirst($f->session) }}</td>
                <td class="px-5 py-3">
                    <span class="px-2 py-1 rounded-full text-xs {{ $ocrCouleur }}">{{ $ocrLibelle }}</span>
                    @if($f->message_erreur)
                        <p class="text-xs text-red-600 mt-1 max-w-48">{{ $f->message_erreur }}</p>
                    @endif
                </td>
                <td class="px-5 py-3">{{ $f->enseignant?->nom_complet }}</td>
                <td class="px-5 py-3"><span class="px-2 py-1 rounded-full text-xs {{ \App\Models\Note::COULEURS[$f->statut] ?? '' }}">{{ \App\Models\Note::STATUTS[$f->statut] ?? $f->statut }}</span></td>
                <td class="px-5 py-3">
                    <div class="flex justify-end gap-2">
                        <a href="{{ route('importation.fichier', $f) }}" target="_blank" title="Voir le scan" class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-primary"><span class="material-symbols-outlined text-[20px]">visibility</span></a>
                        <a href="{{ route('importation.ocr.assistant', $f) }}" title="Assistant OCR & Correction" class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-primary"><span class="material-symbols-outlined text-[20px]">document_scanner</span></a>
                        @if(in_array(auth()->user()->role, ['enseignant', 'scolarite'], true))
                            <form method="POST" action="{{ route('importation.ocr', $f) }}" onsubmit="return confirm('Signaler ce scan comme illisible ?')">
                                @csrf
                                <input type="hidden" name="statut_ocr" value="erreur"/>
                                <input type="hidden" name="message_erreur" value="Scan signalé comme illisible — à renumériser."/>
                                <button title="Signaler erreur OCR" class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-amber-600"><span class="material-symbols-outlined text-[20px]">report_problem</span></button>
                            </form>
                            <a href="{{ route('notes.index', ['module_id' => $f->module_id, 'session' => $f->session, 'feuille' => $f->id]) }}" title="Saisir les notes" class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-primary"><span class="material-symbols-outlined text-[20px]">edit_note</span></a>
                            <form method="POST" action="{{ route('importation.destroy', $f) }}" onsubmit="return confirm('Supprimer ce scan ?')">@csrf @method('DELETE')
                                <button class="size-9 rounded-lg border border-[#e7ebf3] flex items-center justify-center text-[#4c669a] hover:text-red-600"><span class="material-symbols-outlined text-[20px]">delete</span></button></form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-5 py-8 text-center text-[#4c669a]">Aucune feuille importée.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div>{{ $feuilles->links() }}</div>
@endsection
