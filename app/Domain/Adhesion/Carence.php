<?php

namespace App\Domain\Adhesion;

use Carbon\CarbonImmutable;

/**
 * R3 — Carence : elle commence le jour où le frais initial est entièrement payé et dure
 * [durée de carence] mois calendaires. Si le jour n'existe pas dans le mois d'arrivée, on prend
 * le dernier jour du mois (31/12 + 2 mois = 28/02 ou 29/02).
 */
final class Carence
{
    public static function fin(CarbonImmutable $paiementComplet, int $mois): CarbonImmutable
    {
        return $paiementComplet->startOfDay()->addMonthsNoOverflow($mois);
    }

    /** La carence est terminée le jour de sa fin (le passage à « actif » se fait ce jour-là). */
    public static function terminee(?CarbonImmutable $fin, CarbonImmutable $date): bool
    {
        return $fin !== null && $fin->lessThanOrEqualTo($date->startOfDay());
    }
}
