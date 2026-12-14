<?php

namespace App\Support;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Module;
use App\Models\Note;

/**
 * Analyse statistique et prédictive (IA légère) sur les notes d'un module.
 */
class AnalyseNotesIA
{
    /**
     * @return array{
     *     statistiques: array<string, mixed>,
     *     anomalies: array<int, array<string, mixed>>,
     *     predictions: array<int, array<string, mixed>>
     * }
     */
    public static function analyserModule(Module $module, ?AnneeAcademique $annee = null): array
    {
        $notes = Note::with('etudiant')
            ->where('module_id', $module->id)
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->get();

        $moyennes = $notes->pluck('moyenne')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v)->values();
        $effectif = $moyennes->count();
        $moyenne = $effectif ? round($moyennes->avg(), 2) : null;
        $ecartType = 0.0;

        if ($effectif > 1 && $moyenne !== null) {
            $variance = $moyennes->reduce(fn ($carry, $v) => $carry + (($v - $moyenne) ** 2), 0.0) / $effectif;
            $ecartType = round(sqrt($variance), 2);
        }

        $anomalies = [];
        $signaturesNotes = [];

        foreach ($notes as $note) {
            $nom = $note->etudiant?->nom_complet ?? ('Étudiant #'.$note->etudiant_id);

            // 1. Z-score aberrant
            if ($ecartType > 0.5 && $note->moyenne !== null && $moyenne !== null) {
                $z = abs(((float) $note->moyenne - $moyenne) / $ecartType);
                if ($z >= 2.0) {
                    $anomalies[] = [
                        'type' => 'Valeur atypique (Z-score)',
                        'gravite' => $z >= 2.5 ? 'elevee' : 'moderee',
                        'etudiant' => $nom,
                        'detail' => "Moyenne {$note->moyenne}/20 très éloignée de la moyenne du module ({$moyenne}/20, z=".round($z, 2).').',
                    ];
                }
            }

            // 2. Écart critique CC vs Examen
            $continu = collect([$note->note_devoir, $note->note_tp, $note->note_cc])->filter(fn ($v) => $v !== null);
            if ($continu->isNotEmpty() && $note->note_examen !== null) {
                $moyCC = (float) $continu->avg();
                $ecart = abs($moyCC - (float) $note->note_examen);
                if ($ecart >= 8.0) {
                    $anomalies[] = [
                        'type' => 'Écart critique CC / Examen',
                        'gravite' => 'elevee',
                        'etudiant' => $nom,
                        'detail' => 'CC = '.number_format($moyCC, 2, ',', '').' vs Examen = '.number_format((float) $note->note_examen, 2, ',', '').' (écart de '.number_format($ecart, 1, ',', '').' pts).',
                    ];
                }
            }

            // 3. Empreinte de triplet identique suspect
            $cle = implode('|', [$note->note_devoir ?? '-', $note->note_tp ?? '-', $note->note_examen ?? '-']);
            if ($note->note_examen !== null) {
                $signaturesNotes[$cle][] = $nom;
            }
        }

        foreach ($signaturesNotes as $cle => $noms) {
            if (count($noms) >= 3) {
                $anomalies[] = [
                    'type' => 'Profil de notes identique',
                    'gravite' => 'moderee',
                    'etudiant' => implode(', ', array_slice($noms, 0, 4)).(count($noms) > 4 ? '…' : ''),
                    'detail' => count($noms)." étudiants partagent exactement les mêmes notes ({$cle}).",
                ];
            }
        }

        // Prédiction de risque d'ajournement pour chaque étudiant du module
        $etudiants = Etudiant::where('niveau_id', $module->semestre->niveau_id)
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->orderBy('nom')->orderBy('prenom')
            ->get();
        $notesParEtudiant = $notes->keyBy('etudiant_id');
        $predictions = [];

        foreach ($etudiants as $etudiant) {
            $n = $notesParEtudiant->get($etudiant->id);
            $continu = $n ? collect([$n->note_devoir, $n->note_tp, $n->note_cc])->filter(fn ($v) => $v !== null) : collect();
            $moyCC = $continu->isNotEmpty() ? round((float) $continu->avg(), 2) : null;

            $noteExamenRequise = null;
            $risque = 'modere';
            $message = 'Aucune note saisie pour estimer le risque.';

            if ($n && $n->note_examen !== null && $n->moyenne !== null) {
                $moyFinale = (float) $n->moyenne;
                $risque = $moyFinale < 8 ? 'eleve' : ($moyFinale < 10 ? 'modere' : 'faible');
                $message = $moyFinale >= 10
                    ? "Module en voie de validation ({$moyFinale}/20)."
                    : "Risque d’ajournement ({$moyFinale}/20) — rattrapage probable.";
            } elseif ($moyCC !== null) {
                // Moyenne = 0.4 * CC + 0.6 * Examen >= 10 => Examen >= (10 - 0.4 * CC) / 0.6
                $noteExamenRequise = round(max(0, (10 - 0.4 * $moyCC) / 0.6), 2);
                $risque = $noteExamenRequise > 14 ? 'eleve' : ($noteExamenRequise > 10 ? 'modere' : 'faible');
                $message = $noteExamenRequise > 20
                    ? 'Validation impossible en session normale sans compensation.'
                    : "Score minimum requis à l’examen : {$noteExamenRequise}/20 (CC actuel : {$moyCC}/20).";
            }

            $predictions[] = [
                'etudiant' => $etudiant,
                'moyenne_cc' => $moyCC,
                'moyenne_actuelle' => $n?->moyenne,
                'examen_requis' => $noteExamenRequise,
                'risque' => $risque,
                'message' => $message,
            ];
        }

        return [
            'statistiques' => [
                'effectif' => $effectif,
                'moyenne' => $moyenne,
                'ecart_type' => $ecartType,
                'taux_reussite' => $effectif ? round($moyennes->filter(fn ($m) => $m >= 10)->count() / $effectif * 100, 1) : 0,
            ],
            'anomalies' => $anomalies,
            'predictions' => $predictions,
        ];
    }
}
