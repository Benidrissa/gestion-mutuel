<?php

namespace App\Domain\Deces;

/**
 * R8 — Éligibilité à l'appui pour un décès à la date D. L'appui est dû si :
 * 1. la personne décédée est une personne déclarée de l'adhérent, au statut « active » ;
 * 2. l'adhérent principal est actif à la date D (ou à la veille de son propre décès) ;
 * 3. la carence de la personne décédée est terminée à la date D ;
 * 4. l'adhérent n'a pas d'arriérés à la date D.
 * P5 : sinon, l'appui est « en attente de décision » ; seul l'administrateur peut l'accorder.
 */
final class Eligibilite
{
    /** @param list<array{cle: string, ok: bool, libelle: string}> $conditions */
    public function __construct(public readonly array $conditions) {}

    public static function evaluer(bool $personneActive, bool $adherentActif, bool $carenceTerminee, int $arrieres, array $details = []): self
    {
        return new self([
            ['cle' => 'personne', 'ok' => $personneActive, 'libelle' => $personneActive
                ? 'Personne décédée déclarée'.(isset($details['declaree_le']) ? ' le '.$details['declaree_le'] : '').', au statut actif'
                : "La personne décédée n'est pas une personne déclarée active"],
            ['cle' => 'adherent', 'ok' => $adherentActif, 'libelle' => $adherentActif
                ? 'Adhérent principal actif'.(isset($details['actif_depuis']) ? ' depuis le '.$details['actif_depuis'] : '')
                : "L'adhérent principal n'est pas actif à la date du décès".(isset($details['statut']) ? ' ('.$details['statut'].')' : '')],
            ['cle' => 'carence', 'ok' => $carenceTerminee, 'libelle' => $carenceTerminee
                ? 'Carence terminée'
                : 'Carence non terminée'.(isset($details['fin_carence']) ? ' (fin le '.$details['fin_carence'].')' : ' (frais initial non payé)')],
            ['cle' => 'arrieres', 'ok' => $arrieres === 0, 'libelle' => $arrieres === 0
                ? 'Aucun arriéré au moment du décès'
                : 'Arriérés de '.fcfa($arrieres).' au moment du décès'],
        ]);
    }

    public function eligible(): bool
    {
        foreach ($this->conditions as $c) {
            if (! $c['ok']) {
                return false;
            }
        }

        return true;
    }
}
