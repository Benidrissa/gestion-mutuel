<?php

namespace App\Services;

use App\Support\Xlsx\Ecrivain;

/**
 * Modèle Excel de la reprise des données (P22), produit à partir des colonnes d'ImportService :
 * le modèle et l'import ne peuvent pas diverger.
 * - « Lisez-moi » : marche à suivre et explication de chaque colonne, avec un exemple ;
 * - « Adhérents » et « Personnes » : en-tête figé, colonnes au format texte (Excel garde le 0 des
 *   numéros et ne transforme pas les dates), listes déroulantes et aide à la saisie par colonne.
 */
class ModeleImport
{
    public const NOM_FICHIER = 'modele-reprise-mcsd.xlsx';

    public function contenu(): string
    {
        $ecrivain = new Ecrivain;
        $ecrivain->feuille('Lisez-moi', [
            ['largeur' => 30], ['largeur' => 13, 'style' => Ecrivain::PARAGRAPHE],
            ['largeur' => 72, 'style' => Ecrivain::PARAGRAPHE], ['largeur' => 18, 'style' => Ecrivain::PARAGRAPHE],
        ], $this->lisezMoi());
        foreach ([ImportService::FEUILLE_ADHERENTS => ImportService::ADHERENTS, ImportService::FEUILLE_PERSONNES => ImportService::PERSONNES] as $nom => $colonnes) {
            [$largeurs, $entete, $validations] = $this->saisie($colonnes);
            $ecrivain->feuille($nom, $largeurs, [$entete], figerEntete: true, validations: $validations, hauteurEntete: 24);
        }

        return $ecrivain->contenu();
    }

    /** @return list<list<mixed>> */
    private function lisezMoi(): array
    {
        $lignes = [
            [['Reprise des données — modèle à remplir', Ecrivain::TITRE]],
            ['Ce classeur sert à importer en une fois les adhérents déjà inscrits sur papier ou dans un ancien fichier,'],
            ['avec leurs personnes déclarées et leur solde d’ouverture.'],
            [],
            [['Comment faire', Ecrivain::GRAS]],
            ['1. Feuille « Adhérents » : une ligne par adhérent principal, à partir de la ligne 2. Ne changez pas la ligne d’en-tête.'],
            ['2. Feuille « Personnes » : une ligne par personne déclarée (conjoint, enfant, autre), sans l’adhérent principal.'],
            ['3. Enregistrez au format « Classeur Excel (.xlsx) » et déposez le fichier dans l’espace de gestion, page « Reprise des données ».'],
            ['4. Le site vérifie tout le fichier et liste chaque erreur avec sa feuille et sa ligne. Tant qu’il en reste une, rien n’est enregistré.'],
            ['5. Fichier correct : comparez le résumé (adhérents, personnes, dettes et avances) avec vos registres, puis confirmez l’import.'],
            [],
            [['À savoir', Ecrivain::GRAS]],
            ['• Les colonnes marquées * sont obligatoires. Les colonnes ajoutées en plus du modèle sont ignorées.'],
            ['• Les frais initiaux des adhérents repris sont considérés comme payés.'],
            ['• La carence part de la date d’adhésion (de la date de déclaration pour une personne ajoutée plus tard).'],
            ['• Dates au format jj/mm/aaaa (ex. 10/01/2019). Téléphones avec le 0 du début : 07 00 00 00 42.'],
            ['• Une personne est rattachée à son adhérent par le matricule : donnez un matricule (MCSD-0001, MCSD-0002…) à chaque adhérent qui a des personnes.'],
            ['• N’importez un fichier qu’une seule fois : un second import créerait des doublons pour les adhérents sans matricule.'],
            [],
        ];
        foreach ([ImportService::FEUILLE_ADHERENTS => [ImportService::ADHERENTS, 'une ligne par adhérent principal'],
            ImportService::FEUILLE_PERSONNES => [ImportService::PERSONNES, 'une ligne par personne déclarée']] as $feuille => [$colonnes, $sousTitre]) {
            $lignes[] = [["Feuille « {$feuille} » : {$sousTitre}", Ecrivain::GRAS]];
            $lignes[] = [['Colonne', Ecrivain::ENTETE], ['Obligatoire', Ecrivain::ENTETE], ['Ce qu’il faut écrire', Ecrivain::ENTETE], ['Exemple', Ecrivain::ENTETE]];
            foreach ($colonnes as $c) {
                $lignes[] = [
                    [$c['libelle'], Ecrivain::GRAS],
                    [$c['obligatoire'] ? 'oui' : 'non', Ecrivain::PARAGRAPHE],
                    [$c['aide'] !== '' ? $c['aide'] : '—', Ecrivain::PARAGRAPHE],
                    [$c['exemple'], Ecrivain::PARAGRAPHE],
                ];
            }
            $lignes[] = [];
        }

        return $lignes;
    }

    /**
     * Largeur et format des colonnes, ligne d'en-tête, listes déroulantes et aide à la saisie.
     *
     * @return array{0: list<array{largeur: float, style: int}>, 1: list<array{0: string, 1: int}>, 2: list<array<string, mixed>>}
     */
    private function saisie(array $colonnes): array
    {
        $largeurs = [];
        $entete = [];
        $validations = [];
        $i = 0;
        foreach ($colonnes as $c) {
            $lettre = Ecrivain::lettres($i++);
            $titre = $c['libelle'].($c['obligatoire'] ? ' *' : '');
            $largeurs[] = ['largeur' => max(14, mb_strlen($titre) + 4), 'style' => $c['format'] === 'montant' ? Ecrivain::MONTANT : Ecrivain::TEXTE];
            $entete[] = [$titre, Ecrivain::ENTETE];
            $message = trim(($c['obligatoire'] ? 'Obligatoire. ' : '').$c['aide'].($c['exemple'] !== '' ? ' Ex. : '.$c['exemple'] : ''));
            $validation = ['plage' => "{$lettre}2:{$lettre}".(ImportService::MAX_LIGNES + 1), 'titre' => $c['libelle'], 'message' => $message];
            if (isset($c['valeurs'])) {
                $validation += ['liste' => $c['valeurs'], 'erreur' => 'Choisissez une valeur de la liste : '.implode(', ', $c['valeurs']).'.'];
            }
            $validations[] = $validation;
        }

        return [$largeurs, $entete, $validations];
    }
}
