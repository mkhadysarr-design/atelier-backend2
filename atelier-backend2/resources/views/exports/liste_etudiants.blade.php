<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8"/>
<title>Liste des Étudiants — {{ $semestre->niveau->libelle }}</title>
@include('exports._style')
</head>
<body>
<div class="barre">{{ $etudiants->count() }} étudiant(s) — <button onclick="window.print()">🖨 Imprimer / PDF</button></div>
<div class="page">
    @include('exports._entete')
    <h1>LISTE OFFICIELLE DES ÉTUDIANTS</h1>
    <p class="sous-titre">{{ $semestre->niveau->libelle }} — {{ $semestre->libelle }} ({{ $semestre->code }})</p>

    <table>
        <thead>
            <tr>
                <th class="c">#</th><th>Matricule</th><th>Nom</th><th>Prénom</th><th>Email</th><th>Groupe</th><th class="c">Date de naissance</th>
            </tr>
        </thead>
        <tbody>
        @foreach($etudiants as $idx => $e)
            <tr>
                <td class="c">{{ $idx + 1 }}</td>
                <td>{{ $e->matricule }}</td>
                <td class="gras">{{ mb_strtoupper($e->nom) }}</td>
                <td>{{ $e->prenom }}</td>
                <td>{{ $e->email ?? '—' }}</td>
                <td>{{ $e->groupe ?? '—' }}</td>
                <td class="c">{{ $e->date_naissance?->format('d/m/Y') ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="signatures">
        <div>Service de Scolarité<div class="ligne">Signature et cachet</div></div>
        <div>Le Chef de Département<div class="ligne">Visa</div></div>
    </div>
    <p class="note-bas">Document généré par EduSecure — {{ $etudiants->count() }} inscrit(s).</p>
</div>
</body>
</html>
