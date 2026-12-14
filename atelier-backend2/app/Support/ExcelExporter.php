<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

class ExcelExporter
{
    /**
     * Génère un fichier Excel (.xlsx) valide (OOXML) sans dépendance externe.
     *
     * @param  array<int, array<int, string|int|float|null>>  $lignes
     */
    public static function genererXlsx(array $lignes, string $nomFeuille = 'Notes'): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('L’extension PHP zip (ZipArchive) est requise pour générer un fichier XLSX. Activez extension=zip dans php.ini puis redémarrez PHP.');
        }

        $cheminTemp = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($cheminTemp === false) {
            throw new RuntimeException('Impossible de créer le fichier temporaire Excel.');
        }

        $zip = new ZipArchive;
        if ($zip->open($cheminTemp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible d’ouvrir l’archive Excel.');
        }

        $sheetTitle = htmlspecialchars(mb_substr($nomFeuille, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$sheetTitle.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>');

        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE7EBF3"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="1" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            .'</styleSheet>');

        $rowsXml = '';
        foreach ($lignes as $rIndex => $ligne) {
            $rowNum = $rIndex + 1;
            $style = $rIndex === 0 ? ' s="1"' : '';
            $cellsXml = '';
            foreach (array_values($ligne) as $cIndex => $valeur) {
                $colRef = self::colonneLettre($cIndex).$rowNum;
                if (is_int($valeur) || is_float($valeur)) {
                    $cellsXml .= '<c r="'.$colRef.'"'.$style.'><v>'.$valeur.'</v></c>';
                } else {
                    $texte = htmlspecialchars((string) ($valeur ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $cellsXml .= '<c r="'.$colRef.'" t="inlineStr"'.$style.'><is><t>'.$texte.'</t></is></c>';
                }
            }
            $rowsXml .= '<row r="'.$rowNum.'">'.$cellsXml.'</row>';
        }

        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .'</worksheet>');

        $zip->close();

        $contenu = file_get_contents($cheminTemp);
        @unlink($cheminTemp);

        return $contenu !== false ? $contenu : '';
    }

    private static function colonneLettre(int $index): string
    {
        $lettre = '';
        $n = $index;
        while ($n >= 0) {
            $lettre = chr(65 + ($n % 26)).$lettre;
            $n = intdiv($n, 26) - 1;
        }

        return $lettre;
    }
}
