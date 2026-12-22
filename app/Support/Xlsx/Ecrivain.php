<?php

namespace App\Support\Xlsx;

use RuntimeException;
use ZipArchive;

/**
 * Écriture d'un classeur Excel (.xlsx) simple, sans bibliothèque externe : textes et nombres,
 * quelques styles, largeur et format des colonnes, ligne d'en-tête figée, listes déroulantes et
 * messages d'aide à la saisie. Sert au modèle de reprise des données.
 */
final class Ecrivain
{
    // Styles de cellule (indices dans styles.xml).
    public const NORMAL = 0;

    public const ENTETE = 1;      // gras, blanc sur bleu (couleur principale de la charte), à la ligne

    public const TEXTE = 2;       // format « Texte » : Excel garde le 0 du début des numéros

    public const TITRE = 3;       // gras, 14 pt, bleu

    public const GRAS = 4;

    public const PARAGRAPHE = 5;  // à la ligne, aligné en haut

    public const MONTANT = 6;     // # ##0

    /** @var list<array{nom: string, colonnes: list<array{largeur: float, style?: int}>, lignes: list<list<mixed>>, figer: bool, validations: list<array<string, mixed>>, hauteurEntete: ?float}> */
    private array $feuilles = [];

    /**
     * @param  list<array{largeur: float, style?: int}>  $colonnes  largeur (en caractères) et style par défaut de chaque colonne
     * @param  list<list<string|int|null|array{0: string|int|null, 1: int}>>  $lignes  cellule = valeur, ou [valeur, style]
     * @param  list<array{plage: string, liste?: list<string>, titre?: string, message?: string, erreur?: string}>  $validations
     */
    public function feuille(string $nom, array $colonnes, array $lignes, bool $figerEntete = false, array $validations = [], ?float $hauteurEntete = null): self
    {
        if (mb_strlen($nom) > 31 || preg_match('/[\[\]:*?\/\\\\]/', $nom)) {
            throw new RuntimeException("Nom de feuille non valable : {$nom}");
        }
        $this->feuilles[] = ['nom' => $nom, 'colonnes' => $colonnes, 'lignes' => $lignes, 'figer' => $figerEntete, 'validations' => $validations, 'hauteurEntete' => $hauteurEntete];

        return $this;
    }

    /** Contenu binaire du fichier .xlsx. */
    public function contenu(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            $this->enregistrer($tmp);

            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    public function enregistrer(string $chemin): void
    {
        $zip = new ZipArchive;
        if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Impossible d'écrire le classeur {$chemin}");
        }
        $n = count($this->feuilles);
        $zip->addFromString('[Content_Types].xml', $this->typesDeContenu($n));
        $zip->addFromString('_rels/.rels', self::XML.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>');
        $zip->addFromString('docProps/core.xml', self::XML.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>MCSD</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>');
        $zip->addFromString('docProps/app.xml', self::XML.'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>MCSD</Application></Properties>');
        $zip->addFromString('xl/workbook.xml', $this->classeur());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->liensDuClasseur($n));
        $zip->addFromString('xl/styles.xml', self::STYLES);
        foreach ($this->feuilles as $i => $f) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->feuilleXml($f, $i === 0));
        }
        if (! $zip->close()) {
            throw new RuntimeException("Impossible d'écrire le classeur {$chemin}");
        }
    }

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

    private const STYLES = self::XML.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<fonts count="4">'
        .'<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
        .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
        .'<font><b/><sz val="14"/><color rgb="FF0C578B"/><name val="Calibri"/><family val="2"/></font>'
        .'<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
        .'</fonts>'
        .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        .'<fill><patternFill patternType="solid"><fgColor rgb="FF0C578B"/><bgColor indexed="64"/></patternFill></fill></fills>'
        .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        .'<cellXfs count="7">'
        .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        .'<xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        .'</cellXfs>'
        .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        .'</styleSheet>';

    private function typesDeContenu(int $n): string
    {
        $feuilles = '';
        for ($i = 1; $i <= $n; $i++) {
            $feuilles .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return self::XML.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$feuilles
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    private function classeur(): string
    {
        $feuilles = '';
        foreach ($this->feuilles as $i => $f) {
            $feuilles .= '<sheet name="'.self::e($f['nom']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return self::XML.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView activeTab="0"/></bookViews><sheets>'.$feuilles.'</sheets></workbook>';
    }

    private function liensDuClasseur(int $n): string
    {
        $liens = '';
        for ($i = 1; $i <= $n; $i++) {
            $liens .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $liens .= '<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return self::XML.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$liens.'</Relationships>';
    }

    /** @param array{nom: string, colonnes: list<array{largeur: float, style?: int}>, lignes: list<list<mixed>>, figer: bool, validations: list<array<string, mixed>>, hauteurEntete: ?float} $f */
    private function feuilleXml(array $f, bool $active): string
    {
        $vue = '<sheetView workbookViewId="0"'.($active ? ' tabSelected="1"' : '').'>'
            .($f['figer'] ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/>' : '')
            .'</sheetView>';

        $colonnes = '';
        foreach ($f['colonnes'] as $i => $c) {
            $colonnes .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$c['largeur'].'" customWidth="1"'
                .(isset($c['style']) ? ' style="'.$c['style'].'"' : '').'/>';
        }

        $lignes = '';
        foreach ($f['lignes'] as $i => $cellules) {
            $n = $i + 1;
            $hauteur = $n === 1 && $f['hauteurEntete'] ? ' ht="'.$f['hauteurEntete'].'" customHeight="1"' : '';
            $xml = '';
            foreach ($cellules as $j => $cellule) {
                [$valeur, $style] = is_array($cellule) ? $cellule : [$cellule, null];
                if ($valeur === null || $valeur === '') {
                    continue;
                }
                $ref = self::lettres($j).$n;
                $s = $style !== null ? ' s="'.$style.'"' : '';
                $xml .= is_int($valeur)
                    ? '<c r="'.$ref.'"'.$s.'><v>'.$valeur.'</v></c>'
                    : '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.self::e((string) $valeur).'</t></is></c>';
            }
            $lignes .= '<row r="'.$n.'"'.$hauteur.'>'.$xml.'</row>';
        }

        $validations = '';
        foreach ($f['validations'] as $v) {
            $attributs = isset($v['liste']) ? ' type="list"' : '';
            $attributs .= ' allowBlank="1"';
            if (isset($v['message'])) {
                $attributs .= ' showInputMessage="1" promptTitle="'.self::e(mb_substr($v['titre'] ?? '', 0, 32)).'" prompt="'.self::e(mb_substr($v['message'], 0, 255)).'"';
            }
            if (isset($v['liste'])) {
                $attributs .= ' showErrorMessage="1" errorTitle="Valeur non prévue" error="'.self::e(mb_substr($v['erreur'] ?? 'Choisissez une valeur dans la liste.', 0, 225)).'"';
            }
            $validations .= '<dataValidation'.$attributs.' sqref="'.$v['plage'].'">'
                .(isset($v['liste']) ? '<formula1>"'.self::e(implode(',', $v['liste'])).'"</formula1>' : '')
                .'</dataValidation>';
        }

        return self::XML.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews>'.$vue.'</sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .($colonnes !== '' ? '<cols>'.$colonnes.'</cols>' : '')
            .'<sheetData>'.$lignes.'</sheetData>'
            .($validations !== '' ? '<dataValidations count="'.count($f['validations']).'">'.$validations.'</dataValidations>' : '')
            .'<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            .'</worksheet>';
    }

    /** 0 => A, 25 => Z, 26 => AA. */
    public static function lettres(int $colonne): string
    {
        $lettres = '';
        for ($n = $colonne + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $lettres = chr(65 + ($n - 1) % 26).$lettres;
        }

        return $lettres;
    }

    private static function e(string $texte): string
    {
        // Caractères de contrôle interdits en XML (sauf tabulation et retours à la ligne).
        $texte = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texte);

        return htmlspecialchars($texte, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
