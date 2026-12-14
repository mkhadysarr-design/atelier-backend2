<?php

namespace App\Support;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Module;
use App\Models\Note;
use Illuminate\Support\Str;

/**
 * Service d'extraction OCR et de structuration automatique des feuilles de notes.
 */
class OcrExtractor
{
    /**
     * Extrait le texte brut d'un fichier (PDF ou image) sans dépendance bloquante.
     *
     * @return array{texte: string, moteur: string, erreur: ?string}
     */
    public static function extraireTexte(string $contenuBinaire, string $typeFichier): array
    {
        if ($typeFichier === 'pdf') {
            $textePdftotext = self::executerOutilExterne('pdftotext', $contenuBinaire, 'pdf', ['-layout', '-', '-']);
            if ($textePdftotext !== null && trim($textePdftotext) !== '') {
                return ['texte' => trim($textePdftotext), 'moteur' => 'pdftotext', 'erreur' => null];
            }

            $texteNatif = self::extraireTextePdfNatif($contenuBinaire);
            if (trim($texteNatif) !== '') {
                return ['texte' => trim($texteNatif), 'moteur' => 'pdf_native', 'erreur' => null];
            }

            return [
                'texte' => '',
                'moteur' => 'manuel',
                'erreur' => 'Aucun texte exploitable détecté automatiquement dans ce PDF (scan image). Utilisez l’assistant de correction ou saisissez le texte OCR.',
            ];
        }

        $texteTesseract = self::executerTesseract($contenuBinaire, $typeFichier);
        if ($texteTesseract !== null && trim($texteTesseract) !== '') {
            return ['texte' => trim($texteTesseract), 'moteur' => 'tesseract', 'erreur' => null];
        }

        return [
            'texte' => '',
            'moteur' => 'manuel',
            'erreur' => 'OCR image local non disponible sur le serveur. Collez ou corrigez manuellement le relevé ci-dessous.',
        ];
    }

    /**
     * Analyse un texte OCR brut pour détecter automatiquement :
     * matricule, nom de l'étudiant, notes (devoir, TP, CC, examen) et moyenne calculée.
     *
     * @return array{
     *     lignes: array<int, array<string, mixed>>,
     *     resume: array{total: int, reconnus: int, a_verifier: int}
     * }
     */
    public static function analyserFeuille(string $texte, Module $module, ?AnneeAcademique $annee = null): array
    {
        $etudiants = $module->etudiants($annee?->id)
            ->when($annee, fn ($query) => $query->where('etudiants.annee_academique_id', $annee->id))
            ->get();

        $lignesTexte = preg_split('/\r\n|\r|\n/', trim($texte)) ?: [];
        $entetes = self::detecterColonnes($lignesTexte);
        $resultat = [];
        $reconnus = 0;
        $aVerifier = 0;
        $vus = [];

        foreach ($lignesTexte as $index => $ligne) {
            $ligne = trim($ligne);
            if ($ligne === '' || self::estLigneEntete($ligne)) {
                continue;
            }

            $colonnes = self::decouperLigne($ligne);
            $etudiant = self::identifierEtudiant($ligne, $colonnes, $etudiants);
            $valeursNumeriques = self::extraireNotesLigne($colonnes, $entetes);

            // Ignorer les lignes purement décoratives sans étudiant ni note
            if (! $etudiant && empty($valeursNumeriques['notes'])) {
                continue;
            }

            $devoir = $valeursNumeriques['devoir'];
            $tp = $valeursNumeriques['tp'];
            $cc = $valeursNumeriques['cc'];
            $examen = $valeursNumeriques['examen'];
            $moyenneLue = $valeursNumeriques['moyenne_lue'];
            $moyenneCalculee = Note::calculerMoyenne($devoir, $tp, $cc, $examen);

            $anomalies = [];
            if (! $etudiant) {
                $anomalies[] = 'Étudiant non identifié automatiquement';
            } elseif (isset($vus[$etudiant->id])) {
                $anomalies[] = 'Doublon détecté dans la feuille';
            } else {
                $vus[$etudiant->id] = true;
            }

            if ($examen === null && ($devoir !== null || $tp !== null || $cc !== null)) {
                $anomalies[] = 'Note d’examen manquante';
            }

            if ($moyenneLue !== null && $moyenneCalculee !== null && abs($moyenneLue - $moyenneCalculee) > 0.25) {
                $anomalies[] = "Écart entre moyenne lue ({$moyenneLue}) et calculée ({$moyenneCalculee})";
            }

            foreach (['Devoir' => $devoir, 'TP' => $tp, 'CC' => $cc, 'Examen' => $examen] as $label => $val) {
                if ($val !== null && ($val < 0 || $val > 20)) {
                    $anomalies[] = "{$label} hors barème [0-20]";
                }
            }

            $statutLigne = empty($anomalies) && $etudiant ? 'ok' : 'a_verifier';
            if ($etudiant && empty($anomalies)) {
                $reconnus++;
            } else {
                $aVerifier++;
            }

            $resultat[] = [
                'ligne_numero' => $index + 1,
                'texte_brut' => $ligne,
                'etudiant_id' => $etudiant?->id,
                'matricule_detecte' => $etudiant?->matricule ?? self::extraireMatriculeBrut($ligne),
                'nom_detecte' => $etudiant?->nom_complet ?? self::extraireNomBrut($colonnes),
                'devoir' => $devoir,
                'tp' => $tp,
                'cc' => $cc,
                'examen' => $examen,
                'moyenne_lue' => $moyenneLue,
                'moyenne_calculee' => $moyenneCalculee,
                'statut' => $statutLigne,
                'anomalies' => $anomalies,
            ];
        }

        return [
            'lignes' => $resultat,
            'resume' => [
                'total' => count($resultat),
                'reconnus' => $reconnus,
                'a_verifier' => $aVerifier,
            ],
        ];
    }

    /**
     * Extraction native de texte depuis les objets PDF (streams compressés FlateDecode et non compressés).
     */
    private static function extraireTextePdfNatif(string $contenu): string
    {
        $morceaux = [];

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $contenu, $streams)) {
            foreach ($streams[1] as $flux) {
                $decompresse = @gzuncompress($flux);
                $source = $decompresse !== false ? $decompresse : $flux;
                $morceaux = array_merge($morceaux, self::extraireChainesOperateursPdf($source));
            }
        }

        if (empty($morceaux)) {
            $morceaux = self::extraireChainesOperateursPdf($contenu);
        }

        return implode("\n", array_filter(array_map('trim', $morceaux)));
    }

    /**
     * @return array<int, string>
     */
    private static function extraireChainesOperateursPdf(string $source): array
    {
        $lignes = [];
        if (preg_match_all('/BT(.*?)ET/s', $source, $blocs)) {
            foreach ($blocs[1] as $bloc) {
                $tampon = '';
                if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)\s*Tj|\[(.*?)\]\s*TJ/s', $bloc, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        if (isset($m[1]) && $m[1] !== '') {
                            if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/', $m[1], $subs)) {
                                foreach ($subs[0] as $s) {
                                    $tampon .= self::decoderChainePdf($s);
                                }
                            }
                        } else {
                            $tampon .= self::decoderChainePdf($m[0]);
                        }
                        $tampon .= ' ';
                    }
                }
                if (trim($tampon) !== '') {
                    $lignes[] = trim($tampon);
                }
            }
        }

        return $lignes;
    }

    private static function decoderChainePdf(string $brute): string
    {
        if (preg_match('/\((.*)\)/s', $brute, $m)) {
            $texte = $m[1];
            $texte = str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", "\r", "\t"], $texte);

            return preg_replace('/[^\P{C}\t ]+/u', '', $texte) ?? $texte;
        }

        return '';
    }

    private static function executerOutilExterne(string $binaire, string $contenu, string $ext, array $args): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'ocr_');
        if ($tmp === false) {
            return null;
        }

        $fichier = $tmp.'.'.$ext;
        @rename($tmp, $fichier);
        file_put_contents($fichier, $contenu);

        $commande = escapeshellcmd($binaire).' '.escapeshellarg($fichier).' -';
        if ($binaire === 'pdftotext') {
            $commande = 'pdftotext -layout '.escapeshellarg($fichier).' -';
        }

        $descripteurs = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($commande, $descripteurs, $pipes);
        if (! is_resource($process)) {
            @unlink($fichier);

            return null;
        }

        fclose($pipes[0]);
        $sortie = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        @unlink($fichier);

        return $code === 0 && is_string($sortie) ? $sortie : null;
    }

    private static function executerTesseract(string $contenu, string $ext): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'tess_');
        if ($tmp === false) {
            return null;
        }
        $fichier = $tmp.'.'.$ext;
        @rename($tmp, $fichier);
        file_put_contents($fichier, $contenu);

        $process = @proc_open('tesseract '.escapeshellarg($fichier).' stdout -l fra+eng', [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        if (! is_resource($process)) {
            @unlink($fichier);

            return null;
        }

        fclose($pipes[0]);
        $sortie = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        @unlink($fichier);

        return $code === 0 && is_string($sortie) ? $sortie : null;
    }

    /**
     * @param  array<int, string>  $lignes
     * @return array<string, int>
     */
    private static function detecterColonnes(array $lignes): array
    {
        foreach (array_slice($lignes, 0, 5) as $ligne) {
            $cols = self::decouperLigne($ligne);
            if (count($cols) < 2) {
                continue;
            }
            $map = [];
            foreach ($cols as $idx => $col) {
                $norm = Str::lower(Str::ascii(trim($col)));
                if (str_contains($norm, 'devoir')) {
                    $map['devoir'] = $idx;
                } elseif (preg_match('/\btp\b/', $norm)) {
                    $map['tp'] = $idx;
                } elseif (preg_match('/\bcc\b|controle/', $norm)) {
                    $map['cc'] = $idx;
                } elseif (str_contains($norm, 'exam')) {
                    $map['examen'] = $idx;
                } elseif (str_contains($norm, 'moy')) {
                    $map['moyenne'] = $idx;
                }
            }
            if (! empty($map)) {
                return $map;
            }
        }

        return [];
    }

    private static function estLigneEntete(string $ligne): bool
    {
        $norm = Str::lower(Str::ascii($ligne));

        return (str_contains($norm, 'matricule') && (str_contains($norm, 'nom') || str_contains($norm, 'etudiant')))
            || (str_contains($norm, 'devoir') && str_contains($norm, 'examen'));
    }

    /**
     * @return array<int, string>
     */
    private static function decouperLigne(string $ligne): array
    {
        if (preg_match('/[;\t|]/', $ligne)) {
            return array_values(array_filter(array_map('trim', preg_split('/[;\t|]+/', $ligne) ?: []), fn ($v) => $v !== ''));
        }

        if (preg_match('/\s{2,}/', $ligne)) {
            return array_values(array_filter(array_map('trim', preg_split('/\s{2,}/', $ligne) ?: []), fn ($v) => $v !== ''));
        }

        return array_values(array_filter(array_map('trim', preg_split('/\s+/', $ligne) ?: []), fn ($v) => $v !== ''));
    }

    /**
     * @param  array<int, string>  $colonnes
     * @param  \Illuminate\Support\Collection<int, Etudiant>  $etudiants
     */
    private static function identifierEtudiant(string $ligne, array $colonnes, $etudiants): ?Etudiant
    {
        $ligneNorm = Str::lower(Str::ascii($ligne));

        // 1. Recherche par matricule exact
        foreach ($etudiants as $e) {
            if (str_contains($ligneNorm, Str::lower(Str::ascii($e->matricule)))) {
                return $e;
            }
        }

        // 2. Recherche par nom + prénom normalisés
        foreach ($etudiants as $e) {
            $nom = Str::lower(Str::ascii($e->nom));
            $prenom = Str::lower(Str::ascii($e->prenom));
            if ($nom !== '' && $prenom !== '' && str_contains($ligneNorm, $nom) && str_contains($ligneNorm, $prenom)) {
                return $e;
            }
        }

        // 3. Recherche par nom seul si non ambigu dans la colonne texte
        $texteColonnes = Str::lower(Str::ascii(implode(' ', array_filter($colonnes, fn ($c) => ! is_numeric(str_replace(',', '.', $c))))));
        $candidats = $etudiants->filter(fn (Etudiant $e) => mb_strlen($e->nom) >= 3 && str_contains($texteColonnes, Str::lower(Str::ascii($e->nom))));
        if ($candidats->count() === 1) {
            return $candidats->first();
        }

        return null;
    }

    /**
     * @param  array<int, string>  $colonnes
     * @param  array<string, int>  $entetes
     * @return array{devoir: ?float, tp: ?float, cc: ?float, examen: ?float, moyenne_lue: ?float, notes: array<int, float>}
     */
    private static function extraireNotesLigne(array $colonnes, array $entetes): array
    {
        $devoir = $tp = $cc = $examen = $moyenneLue = null;

        if (! empty($entetes)) {
            $lire = function (string $cle) use ($colonnes, $entetes): ?float {
                if (! isset($entetes[$cle], $colonnes[$entetes[$cle]])) {
                    return null;
                }

                return self::versNote($colonnes[$entetes[$cle]]);
            };
            $devoir = $lire('devoir');
            $tp = $lire('tp');
            $cc = $lire('cc');
            $examen = $lire('examen');
            $moyenneLue = $lire('moyenne');

            $notes = array_values(array_filter([$devoir, $tp, $cc, $examen], fn ($n) => $n !== null));

            return [
                'devoir' => $devoir,
                'tp' => $tp,
                'cc' => $cc,
                'examen' => $examen,
                'moyenne_lue' => $moyenneLue,
                'notes' => $notes,
            ];
        }

        // Heuristique sans en-tête explicite : collecter les nombres de la ligne (après texte/matricule)
        $notes = [];
        foreach ($colonnes as $idx => $col) {
            if ($idx === 0 && preg_match('/[A-Za-z-]/', $col)) {
                continue;
            }
            $val = self::versNote($col);
            if ($val !== null) {
                $notes[] = $val;
            }
        }

        $count = count($notes);
        if ($count === 1) {
            $examen = $notes[0];
        } elseif ($count === 2) {
            [$devoir, $examen] = $notes;
        } elseif ($count === 3) {
            [$devoir, $tp, $examen] = $notes;
        } elseif ($count === 4) {
            [$devoir, $tp, $examen, $moyenneLue] = $notes;
        } elseif ($count >= 5) {
            [$devoir, $tp, $cc, $examen, $moyenneLue] = array_slice($notes, 0, 5);
        }

        return [
            'devoir' => $devoir,
            'tp' => $tp,
            'cc' => $cc,
            'examen' => $examen,
            'moyenne_lue' => $moyenneLue,
            'notes' => $notes,
        ];
    }

    private static function versNote(string $valeur): ?float
    {
        $nettoyee = str_replace(',', '.', trim($valeur));
        $nettoyee = preg_replace('/\/20$/', '', $nettoyee) ?? $nettoyee;
        if (! preg_match('/^-?\d+(?:\.\d{1,2})?$/', $nettoyee)) {
            return null;
        }
        $num = (float) $nettoyee;
        if ($num > 2000) {
            // Année ou identifiant numérique type 2023
            return null;
        }

        return round($num, 2);
    }

    private static function extraireMatriculeBrut(string $ligne): ?string
    {
        if (preg_match('/\b([A-Z0-9]{2,6}-[A-Z0-9]{2,6})\b/i', $ligne, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * @param  array<int, string>  $colonnes
     */
    private static function extraireNomBrut(array $colonnes): ?string
    {
        $mots = [];
        foreach ($colonnes as $col) {
            if (! is_numeric(str_replace(',', '.', $col)) && ! preg_match('/^\d{4}-/', $col) && preg_match('/[A-Za-zÀ-ÿ]{2,}/', $col)) {
                $mots[] = $col;
            }
        }

        return ! empty($mots) ? implode(' ', array_slice($mots, 0, 3)) : null;
    }
}
