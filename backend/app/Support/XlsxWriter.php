<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Générateur minimal de classeurs Excel (.xlsx, Office Open XML).
 *
 * Évite l'ajout d'une dépendance externe : s'appuie uniquement sur
 * l'extension PHP « zip », déjà présente dans l'image Docker.
 * Gère plusieurs feuilles, une ligne d'en-tête en gras, les nombres
 * et les textes (chaînes en ligne, échappées).
 */
class XlsxWriter
{
    /** @var array<int, array{nom: string, xml: string}> */
    private array $feuilles = [];

    /**
     * @param  array<int, string>  $entetes
     * @param  iterable<int, array<int, mixed>>  $lignes
     */
    public function ajouterFeuille(string $nom, array $entetes, iterable $lignes): self
    {
        $nom = $this->nomFeuille($nom);
        $xml = '';
        $numLigne = 1;

        $xml .= $this->ligne($numLigne++, $entetes, true);
        foreach ($lignes as $ligne) {
            $xml .= $this->ligne($numLigne++, array_values($ligne), false);
        }

        $nbCol = max(1, count($entetes));
        $cols  = '<cols><col min="1" max="' . $nbCol . '" width="22" customWidth="1"/></cols>';

        $this->feuilles[] = [
            'nom' => $nom,
            'xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                . $cols
                . '<sheetData>' . $xml . '</sheetData>'
                . '</worksheet>',
        ];

        return $this;
    }

    public function enregistrer(string $chemin): void
    {
        if ($this->feuilles === []) {
            $this->ajouterFeuille('Feuille1', [''], []);
        }

        $zip = new ZipArchive();
        if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Impossible de créer le fichier Excel : {$chemin}");
        }

        $n = count($this->feuilles);

        $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $n; $i++) {
            $types .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $types .= '</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $sheets = '';
        $wbRels = '';
        foreach ($this->feuilles as $i => $f) {
            $id = $i + 1;
            $sheets .= '<sheet name="' . $this->esc($f['nom']) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
            $wbRels .= '<Relationship Id="rId' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $id . '.xml"/>';
        }
        $wbRels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheets . '</sheets></workbook>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF055F2D"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $zip->addFromString('[Content_Types].xml', $types);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels . '</Relationships>');
        $zip->addFromString('xl/styles.xml', $styles);
        foreach ($this->feuilles as $i => $f) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $f['xml']);
        }
        $zip->close();
    }

    // ── Internes ─────────────────────────────────────────────────────────────

    private function ligne(int $num, array $valeurs, bool $entete): string
    {
        $xml = '<row r="' . $num . '">';
        foreach ($valeurs as $i => $v) {
            $ref   = $this->colonne($i) . $num;
            $style = $entete ? ' s="1"' : '';

            if ($v === null || $v === '') {
                $xml .= '<c r="' . $ref . '"' . $style . '/>';
            } elseif ((is_int($v) || is_float($v)) && ! $entete) {
                $xml .= '<c r="' . $ref . '"' . $style . '><v>' . $v . '</v></c>';
            } else {
                $xml .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">'
                    . $this->esc((string) $v) . '</t></is></c>';
            }
        }

        return $xml . '</row>';
    }

    private function colonne(int $index): string
    {
        $s = '';
        $index++;
        while ($index > 0) {
            $m = ($index - 1) % 26;
            $s = chr(65 + $m) . $s;
            $index = intdiv($index - $m - 1, 26);
        }

        return $s;
    }

    private function nomFeuille(string $nom): string
    {
        $nom = preg_replace('/[\[\]\:\*\?\/\\\\]/', ' ', $nom) ?? 'Feuille';

        return mb_substr(trim($nom) ?: 'Feuille', 0, 31);
    }

    private function esc(string $v): string
    {
        // Supprime les caractères de contrôle interdits en XML 1.0
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? '';

        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
