<?php

namespace App\Domain\Compte;

/** Mouvement simplifié pour le calcul des affectations (R6). */
final class Mouvement
{
    public function __construct(
        public readonly int $id,
        public readonly string $date,      // Y-m-d
        public readonly int $debit,
        public readonly int $credit,
        public readonly ?string $echeance = null, // Y-m-d, date limite d'une somme due
    ) {}
}
