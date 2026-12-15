<?php

namespace App\Domain\Adhesion;

use App\Enums\StatutPersonne;
use Carbon\CarbonImmutable;

/**
 * R1 — Positions : chaque personne déclarée au statut « active », adhérent principal compris.
 * Une personne décédée ou retirée ne compte plus pour les appels lancés à partir de la date de
 * son décès ou de son retrait. P3 : chaque membre de la famille nucléaire compte pour une
 * position (paramètre ; sinon la famille compte pour une seule).
 */
final class Positions
{
    /**
     * @param  iterable<object{declared_on: CarbonImmutable, status: StatutPersonne, status_on: ?CarbonImmutable, is_nuclear_family: bool}>  $personnes
     */
    public static function aLaDate(iterable $personnes, CarbonImmutable $date, bool $uneParMembreFamille = true): int
    {
        $jour = $date->startOfDay();
        $total = 0;
        $famille = 0;

        foreach ($personnes as $p) {
            if ($p->declared_on->startOfDay()->greaterThan($jour)) {
                continue; // déclarée après la date
            }
            $sortie = $p->status !== StatutPersonne::Active && $p->status_on !== null && $p->status_on->startOfDay()->lessThanOrEqualTo($jour);
            if ($sortie || ($p->status !== StatutPersonne::Active && $p->status_on === null)) {
                continue;
            }
            if ($p->is_nuclear_family && ! $uneParMembreFamille) {
                $famille = 1;
            } else {
                $total++;
            }
        }

        return $total + $famille;
    }
}
