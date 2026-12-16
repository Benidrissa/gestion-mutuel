<?php

namespace App\Support\Xlsx;

use Carbon\CarbonImmutable;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * Lecture d'un classeur Excel (.xlsx) sans bibliothèque externe (ZipArchive + XMLReader), pour la
 * reprise des données. Chaque cellule est rendue en texte :
 * - les nombres sans décimale inutile (3000 et non 3000.0) ;
 * - les cellules au format date en jj/mm/aaaa ;
 * - les textes tels quels (texte partagé, texte en ligne, résultat de formule).
 *
 * Protections : taille décompressée limitée par partie, aucun DTD accepté (donc aucune entité
 * externe), aucun accès réseau pendant la lecture.
 */
final class Lecteur
{
    /** Taille décompressée maximale d'une partie du classeur (une feuille, les textes partagés…). */
    public const TAILLE_MAX = 30 * 1024 * 1024;

    public const ILLISIBLE = 'Ce fichier n’est pas un classeur Excel lisible. Ouvrez-le dans Excel (ou LibreOffice), choisissez « Enregistrer sous » puis le format « Classeur Excel (.xlsx) », et déposez ce nouveau fichier.';

    /** Formats de date prédéfinis d'Excel (numFmtId), heures exclues. */
    private const FORMATS_DATE = [14, 15, 16, 17, 22, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 50, 51, 52, 53, 54, 55, 56, 57, 58];

    /**
     * Feuilles du classeur : nom de la feuille => [n° de ligne Excel => [n° de colonne (A = 0) => texte]].
     * Seules les lignes et les cellules non vides sont rendues.
     *
     * @return array<string, array<int, array<int, string>>>
     */
    public static function lire(string $chemin): array
    {
        $zip = new ZipArchive;
        if (! is_file($chemin) || $zip->open($chemin, ZipArchive::RDONLY) !== true) {
            throw new ClasseurIllisible(self::ILLISIBLE);
        }
        $erreursLibxml = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $classeur = self::partie($zip, 'xl/workbook.xml');
            if ($classeur === null) {
                throw new ClasseurIllisible(self::ILLISIBLE);
            }
            $liens = self::relations(self::partie($zip, 'xl/_rels/workbook.xml.rels') ?? '');
            [$feuilles, $date1904] = self::feuillesDuClasseur($classeur);

            $cheminTextes = 'xl/sharedStrings.xml';
            $cheminStyles = 'xl/styles.xml';
            foreach ($liens as $lien) {
                if (str_ends_with($lien['type'], '/sharedStrings')) {
                    $cheminTextes = self::cible($lien['cible']);
                } elseif (str_ends_with($lien['type'], '/styles')) {
                    $cheminStyles = self::cible($lien['cible']);
                }
            }
            $textes = self::textesPartages(self::partie($zip, $cheminTextes) ?? '');
            $stylesDate = self::stylesDate(self::partie($zip, $cheminStyles) ?? '');

            $resultat = [];
            foreach ($feuilles as $nom => $idLien) {
                $cible = isset($liens[$idLien]) ? self::cible($liens[$idLien]['cible']) : null;
                $xml = $cible ? self::partie($zip, $cible) : null;
                if ($xml !== null) {
                    $resultat[$nom] = self::lignes($xml, $textes, $stylesDate, $date1904);
                }
            }

            return $resultat;
        } catch (ClasseurIllisible $e) {
            throw $e;
        } catch (Throwable) {
            throw new ClasseurIllisible(self::ILLISIBLE);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erreursLibxml);
            $zip->close();
        }
    }

    /** Contenu d'une partie du classeur, ou null si elle n'existe pas. */
    private static function partie(ZipArchive $zip, string $nom): ?string
    {
        $info = $zip->statName($nom);
        if ($info === false) {
            return null;
        }
        if ($info['size'] > self::TAILLE_MAX) {
            throw new ClasseurIllisible('Le classeur est trop volumineux une fois décompressé : découpez-le en plusieurs fichiers.');
        }
        $xml = $zip->getFromName($nom);
        if ($xml === false) {
            throw new ClasseurIllisible(self::ILLISIBLE);
        }
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new ClasseurIllisible(self::ILLISIBLE);
        }

        return $xml;
    }

    private static function lecteur(string $xml): XMLReader
    {
        $r = new XMLReader;
        if (! $r->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
            throw new ClasseurIllisible(self::ILLISIBLE);
        }

        return $r;
    }

    /** Lit le nœud suivant ; une erreur de syntaxe XML rend le fichier illisible. */
    private static function suivant(XMLReader $r): bool
    {
        $ok = $r->read();
        if (! $ok && libxml_get_last_error() !== false) {
            throw new ClasseurIllisible(self::ILLISIBLE);
        }

        return $ok;
    }

    /** @return array<string, array{cible: string, type: string}> Id => cible et type */
    private static function relations(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        $liens = [];
        $r = self::lecteur($xml);
        while (self::suivant($r)) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'Relationship') {
                $liens[(string) $r->getAttribute('Id')] = ['cible' => (string) $r->getAttribute('Target'), 'type' => (string) $r->getAttribute('Type')];
            }
        }

        return $liens;
    }

    /** Chemin d'une partie à partir de la cible d'une relation du classeur (relative à xl/ ou absolue). */
    private static function cible(string $cible): string
    {
        return str_starts_with($cible, '/') ? ltrim($cible, '/') : 'xl/'.preg_replace('#^\./#', '', $cible);
    }

    /** @return array{0: array<string, string>, 1: bool} feuilles (nom => Id de relation) et calendrier 1904 */
    private static function feuillesDuClasseur(string $xml): array
    {
        $feuilles = [];
        $date1904 = false;
        $r = self::lecteur($xml);
        while (self::suivant($r)) {
            if ($r->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($r->localName === 'workbookPr') {
                $date1904 = in_array($r->getAttribute('date1904'), ['1', 'true'], true);
            } elseif ($r->localName === 'sheet') {
                $id = null;
                if ($r->moveToFirstAttribute()) {
                    do {
                        if ($r->localName === 'id' && $r->namespaceURI !== '') {
                            $id = $r->value;
                        }
                    } while ($r->moveToNextAttribute());
                    $r->moveToElement();
                }
                $feuilles[(string) $r->getAttribute('name')] = (string) $id;
            }
        }

        return [$feuilles, $date1904];
    }

    /** @return list<string> */
    private static function textesPartages(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        $textes = [];
        $courant = null;
        $phonetique = 0;
        $r = self::lecteur($xml);
        while (self::suivant($r)) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'si' && $r->isEmptyElement) {
                    $textes[] = '';
                } elseif ($r->localName === 'si') {
                    $courant = '';
                } elseif ($r->localName === 'rPh' && ! $r->isEmptyElement) {
                    $phonetique++; // lecture phonétique (japonais) : pas dans le texte affiché
                } elseif ($r->localName === 't' && $phonetique === 0 && $courant !== null) {
                    $courant .= $r->readString();
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'si') {
                    $textes[] = self::decoder((string) $courant);
                    $courant = null;
                } elseif ($r->localName === 'rPh') {
                    $phonetique--;
                }
            }
        }

        return $textes;
    }

    /** @return array<int, bool> indice de style de cellule (attribut s) => vrai si c'est un format de date */
    private static function stylesDate(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        $formats = [];
        $styles = [];
        $dansCellXfs = false;
        $r = self::lecteur($xml);
        while (self::suivant($r)) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'numFmt') {
                    $formats[(int) $r->getAttribute('numFmtId')] = self::estFormatDate((string) $r->getAttribute('formatCode'));
                } elseif ($r->localName === 'cellXfs') {
                    $dansCellXfs = ! $r->isEmptyElement;
                } elseif ($r->localName === 'xf' && $dansCellXfs) {
                    $id = (int) $r->getAttribute('numFmtId');
                    $styles[] = $formats[$id] ?? in_array($id, self::FORMATS_DATE, true);
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'cellXfs') {
                $dansCellXfs = false;
            }
        }

        return $styles;
    }

    /** Format personnalisé de date : contient j/a (d/y) hors texte entre guillemets, crochets et caractères échappés. */
    private static function estFormatDate(string $code): bool
    {
        $code = preg_replace(['/"[^"]*"/', '/\[[^\]]*\]/', '/\\\\./', '/_./', '/\*./'], '', $code);

        return (bool) preg_match('/[dy]/i', (string) $code);
    }

    /**
     * @param  list<string>  $textes
     * @param  array<int, bool>  $stylesDate
     * @return array<int, array<int, string>>
     */
    private static function lignes(string $xml, array $textes, array $stylesDate, bool $date1904): array
    {
        $lignes = [];
        $ligne = 0;
        $cellules = [];
        $colonne = -1;
        $r = self::lecteur($xml);
        while (self::suivant($r)) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'row') {
                $ligne = ($n = (int) $r->getAttribute('r')) > 0 ? $n : $ligne + 1;
                $cellules = [];
                $colonne = -1;
                if ($r->isEmptyElement) {
                    continue;
                }
            } elseif ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'c') {
                $ref = (string) $r->getAttribute('r');
                $colonne = $ref !== '' ? self::colonne($ref) : $colonne + 1;
                $type = (string) ($r->getAttribute('t') ?? 'n');
                $style = (int) $r->getAttribute('s');
                [$valeur, $texte] = $r->isEmptyElement ? [null, ''] : self::contenuCellule($r);
                $cellule = self::convertir($type ?: 'n', $valeur, $texte, $textes, $stylesDate[$style] ?? false, $date1904);
                if (trim($cellule) !== '') {
                    $cellules[$colonne] = $cellule;
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'row') {
                if ($cellules !== []) {
                    $lignes[$ligne] = $cellules;
                }
                $cellules = [];
            }
        }

        return $lignes;
    }

    /** @return array{0: ?string, 1: string} valeur brute (<v>) et texte en ligne (<is>) */
    private static function contenuCellule(XMLReader $r): array
    {
        $profondeur = $r->depth;
        $valeur = null;
        $texte = '';
        $phonetique = 0;
        while (self::suivant($r)) {
            if ($r->nodeType === XMLReader::END_ELEMENT && $r->depth === $profondeur) {
                break;
            }
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'v') {
                    $valeur = $r->readString();
                } elseif ($r->localName === 'rPh' && ! $r->isEmptyElement) {
                    $phonetique++;
                } elseif ($r->localName === 't' && $phonetique === 0) {
                    $texte .= $r->readString();
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'rPh') {
                $phonetique--;
            }
        }

        return [$valeur, self::decoder($texte)];
    }

    /** @param list<string> $textes */
    private static function convertir(string $type, ?string $valeur, string $texte, array $textes, bool $estDate, bool $date1904): string
    {
        $valeur ??= '';

        return match ($type) {
            's' => $textes[(int) $valeur] ?? '',
            'inlineStr' => $texte,
            'str', 'e' => self::decoder($valeur),
            'b' => $valeur === '1' ? 'VRAI' : 'FAUX',
            'd' => self::dateIso($valeur),
            default => self::nombre($valeur, $estDate, $date1904),
        };
    }

    private static function nombre(string $valeur, bool $estDate, bool $date1904): string
    {
        if (! is_numeric($valeur)) {
            return $valeur;
        }
        $n = (float) $valeur;
        if ($estDate && $n >= 1 && $n < 2958466) {
            return self::dateSerie((int) floor($n), $date1904);
        }
        if (floor($n) === $n && abs($n) < 1e15) {
            return sprintf('%.0f', $n);
        }

        return (string) $n;
    }

    /** Numéro de série Excel en jj/mm/aaaa (calendrier 1900, avec le faux 29/02/1900, ou 1904). */
    private static function dateSerie(int $serie, bool $date1904): string
    {
        $origine = match (true) {
            $date1904 => CarbonImmutable::create(1904, 1, 1),
            $serie >= 61 => CarbonImmutable::create(1899, 12, 30),
            default => CarbonImmutable::create(1899, 12, 31),
        };

        return $origine->addDays($serie)->format('d/m/Y');
    }

    private static function dateIso(string $valeur): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $valeur, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : $valeur;
    }

    /** « C12 » => 2 (A = 0). */
    private static function colonne(string $ref): int
    {
        preg_match('/^[A-Z]+/i', $ref, $m);
        $n = 0;
        foreach (str_split(strtoupper($m[0] ?? 'A')) as $lettre) {
            $n = $n * 26 + (ord($lettre) - 64);
        }

        return $n - 1;
    }

    /** Caractères échappés par Excel : « _x000D_ » => retour chariot. */
    private static function decoder(string $texte): string
    {
        if (! str_contains($texte, '_x')) {
            return $texte;
        }

        return (string) preg_replace_callback('/_x([0-9A-Fa-f]{4})_/', fn ($m) => mb_chr(hexdec($m[1]), 'UTF-8'), $texte);
    }
}
