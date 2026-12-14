<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8"/>
<title>Rapport Statistique — {{ $semestre->niveau->libelle }} {{ $semestre->code }}</title>
@include('exports._style')
</head>
<body>
<div class="barre">Rapport Statistique ({{ $semestre->niveau->code }} {{ $semestre->code }}) — <button onclick="window.print()">🖨 Imprimer / PDF</button></div>
<div class="page">
    @include('exports._entete')
    <h1>RAPPORT STATISTIQUE DES RÉSULTATS</h1>
    <p class="sous-titre">{{ $semestre->niveau->libelle }} — {{ $semestre->libelle }} ({{ $semestre->code }}) — Session {{ $session }}</p>

    <div class="resultat" style="margin-bottom: 16px;">
        <div>Effectif évalué<b>{{ $effectif }}</b></div>
        <div>Admis(es)<b>{{ $admis }}</b></div>
        <div>Ajourné(e)s<b>{{ $ajournes }}</b></div>
        <div>En attente<b>{{ $attente }}</b></div>
        <div>Taux de réussite<b>{{ $effectif ? number_format($admis / $effectif * 100, 1, ',', '') : '0,0' }} %</b></div>
        <div>Moyenne promo<b>{{ $moyennePromo !== null ? number_format($moyennePromo, 2, ',', '').' / 20' : '—' }}</b></div>
    </div>

    <h3 style="margin: 14px 0 6px; font-size: 13px;">Distribution des moyennes générales</h3>
    <table>
        <thead>
            <tr><th>Tranche</th><th class="c">Effectif</th><th class="c">Part (%)</th></tr>
        </thead>
        <tbody>
        @foreach($tranches as $libelle => $nb)
            <tr>
                <td>{{ $libelle }} / 20</td>
                <td class="c gras">{{ $nb }}</td>
                <td class="c">{{ $effectif ? number_format($nb / $effectif * 100, 1, ',', '') : '0,0' }} %</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h3 style="margin: 16px 0 6px; font-size: 13px;">Analyse par module</h3>
    <table>
        <thead>
            <tr>
                <th>Code</th><th>Intitulé du module</th><th class="c">Évalués</th><th class="c">Moyenne</th><th class="c">Min</th><th class="c">Max</th><th class="c">Taux réussite</th>
            </tr>
        </thead>
        <tbody>
        @foreach($statsModules as $sm)
            <tr>
                <td>{{ $sm['module']->code }}</td>
                <td>{{ $sm['module']->intitule }}</td>
                <td class="c">{{ $sm['effectif'] }}</td>
                <td class="c gras {{ $sm['moyenne'] !== null && $sm['moyenne'] < 10 ? 'rouge' : '' }}">{{ $sm['moyenne'] !== null ? number_format($sm['moyenne'], 2, ',', '') : '—' }}</td>
                <td class="c">{{ $sm['min'] !== null ? number_format($sm['min'], 2, ',', '') : '—' }}</td>
                <td class="c">{{ $sm['max'] !== null ? number_format($sm['max'], 2, ',', '') : '—' }}</td>
                <td class="c">{{ number_format($sm['taux_reussite'], 1, ',', '') }} %</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="signatures">
        <div>Le Chef de Filière<div class="ligne">Signature</div></div>
        <div>La Direction Académique<div class="ligne">Visa et cachet</div></div>
    </div>
    <p class="note-bas">Rapport statistique généré automatiquement par EduSecure sur la base des notes validées et verrouillées.</p>
</div>
</body>
</html>
