<?php

namespace Tests\Unit\Support;

use App\Support\Xlsx\ClasseurIllisible;
use App\Support\Xlsx\Ecrivain;
use App\Support\Xlsx\Lecteur;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/** Lecture et écriture des classeurs Excel de la reprise des données (P22), sans bibliothèque externe. */
class ClasseurXlsxTest extends TestCase
{
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    public function test_aller_retour_ecrivain_lecteur(): void
    {
        $chemin = $this->fichier();
        (new Ecrivain)
            ->feuille('Adhérents', [['largeur' => 14, 'style' => Ecrivain::TEXTE]], [
                [['Matricule', Ecrivain::ENTETE], ['Nom', Ecrivain::ENTETE]],
                ['MCSD-0042', 'KOUASSI & fils <test> « é »', null, -3000],
                [],
                ['', 'Ligne 4'],
            ], figerEntete: true, validations: [['plage' => 'A2:A10', 'liste' => ['F', 'M'], 'titre' => 'Sexe', 'message' => 'F ou M.']])
            ->feuille('Personnes', [], [['Lien']])
            ->enregistrer($chemin);

        $feuilles = Lecteur::lire($chemin);

        $this->assertSame(['Adhérents', 'Personnes'], array_keys($feuilles));
        $this->assertSame([
            1 => [0 => 'Matricule', 1 => 'Nom'],
            2 => [0 => 'MCSD-0042', 1 => 'KOUASSI & fils <test> « é »', 3 => '-3000'],
            4 => [1 => 'Ligne 4'],
        ], $feuilles['Adhérents'], 'lignes vides sautées, numéros de ligne et de colonne conservés');
        $this->assertSame([1 => [0 => 'Lien']], $feuilles['Personnes']);
        $this->assertSame('AA', Ecrivain::lettres(26));
    }

    /** Ce qu'écrit Excel : textes partagés, dates en numéro de série, lignes sans attribut r, préfixe d'espace de noms. */
    public function test_classeur_au_format_d_excel(): void
    {
        $chemin = $this->classeur([
            'xl/workbook.xml' => '<x:workbook xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<x:sheets><x:sheet name="Adhérents" sheetId="1" r:id="rId3"/></x:sheets></x:workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/feuille.xml"/>'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="/xl/styles.xml"/>'
                .'</Relationships>',
            'xl/sharedStrings.xml' => '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="4" uniqueCount="4">'
                .'<si><t>Nom</t></si>'
                .'<si><r><rPr><b/></rPr><t>KOFFI</t></r><r><t xml:space="preserve"> Aya</t></r><rPh sb="0" eb="1"><t>ignoré</t></rPh></si>'
                .'<si><t>ligne 1_x000D_</t></si>'
                .'<si/>'
                .'</sst>',
            'xl/styles.xml' => '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy;@"/><numFmt numFmtId="165" formatCode="#,##0\ &quot;F CFA&quot;;[Red]\-#,##0"/></numFmts>'
                .'<cellStyleXfs count="1"><xf numFmtId="0"/></cellStyleXfs>'
                .'<cellXfs count="5"><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/><xf numFmtId="165"/><xf numFmtId="49"/></cellXfs>'
                .'</styleSheet>',
            'xl/worksheets/feuille.xml' => '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                .'<row><c t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row>'
                .'<row><c s="1"><v>43475</v></c><c s="2"><v>25641.5</v></c><c s="3"><v>-3000</v></c><c s="4"><v>708091011</v></c><c><v>1234.5</v></c></row>'
                .'<row r="5"><c r="A5" t="b"><v>1</v></c><c r="B5" t="str"><f>A1</f><v>Nom</v></c><c r="C5" t="inlineStr"><is><t>en ligne</t></is></c><c r="D5" t="s"><v>2</v></c><c r="E5" t="s"><v>3</v></c></row>'
                .'<row r="6"><c r="A6" s="1"/></row>'
                .'</sheetData></worksheet>',
        ]);

        $lignes = Lecteur::lire($chemin)['Adhérents'];

        $this->assertSame([0 => 'Nom', 2 => 'KOFFI Aya'], $lignes[1], 'texte enrichi recomposé, lecture phonétique ignorée');
        $this->assertSame('10/01/2019', $lignes[2][0], 'format de date prédéfini 14');
        $this->assertSame('14/03/1970', $lignes[2][1], 'format de date personnalisé, heure ignorée');
        $this->assertSame('-3000', $lignes[2][2], 'format monétaire : un nombre, pas une date');
        $this->assertSame('708091011', $lignes[2][3], 'nombre au format texte : rendu tel quel');
        $this->assertSame('1234.5', $lignes[2][4]);
        $this->assertSame(['VRAI', 'Nom', 'en ligne', "ligne 1\r"], array_values($lignes[5]));
        $this->assertArrayNotHasKey(6, $lignes, 'ligne sans valeur sautée');
    }

    public function test_calendrier_1904(): void
    {
        $chemin = $this->classeur([
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<workbookPr date1904="1"/><sheets><sheet name="F" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" s="1"><v>42013</v></c></row></sheetData></worksheet>',
        ]);

        $this->assertSame('10/01/2019', Lecteur::lire($chemin)['F'][1][0]);
    }

    public function test_fichiers_refuses(): void
    {
        $texte = $this->fichier();
        file_put_contents($texte, "matricule;nom\nMCSD-0001;Adhérent fictif\n");
        $sansClasseur = $this->classeur(['docProps/app.xml' => '<Properties/>']);
        $entite = $this->classeur([
            'xl/workbook.xml' => '<!DOCTYPE workbook [<!ENTITY x SYSTEM "file:///etc/passwd">]><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="&x;" sheetId="1"/></sheets></workbook>',
        ]);
        $casse = $this->classeur([
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="F" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => '<worksheet><sheetData><row><c><v>1</v></row></sheetData>',
        ]);

        foreach ([$texte, $sansClasseur, $entite, $casse, '/chemin/introuvable.xlsx'] as $chemin) {
            try {
                Lecteur::lire($chemin);
                $this->fail("Fichier accepté à tort : {$chemin}");
            } catch (ClasseurIllisible $e) {
                $this->assertStringContainsString('Enregistrer sous', $e->getMessage());
            }
        }
    }

    private function fichier(): string
    {
        return $this->fichiers[] = tempnam(sys_get_temp_dir(), 'xlsx-test');
    }

    /** @param array<string, string> $parties */
    private function classeur(array $parties): string
    {
        $chemin = $this->fichier();
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($parties as $nom => $xml) {
            $zip->addFromString($nom, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$xml);
        }
        $zip->close();

        return $chemin;
    }
}
