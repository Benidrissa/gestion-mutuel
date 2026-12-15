<?php

namespace App\Domain\Compte;

/**
 * R5 / R7 — situation d'un compte à une date.
 * - Solde = paiements − sommes dues (négatif : reste à payer ; positif : avance).
 * - Arriérés = reste à payer des contributions dont la date limite est passée.
 * - Contribution en cours = reste à payer des contributions dont la date limite n'est pas passée.
 * - Frais initial dû = reste à payer du frais initial (à part, pas dans les arriérés).
 */
final class Situation
{
    public function __construct(
        public readonly int $solde,
        public readonly int $arrieres,
        public readonly int $contributionEnCours,
        public readonly int $fraisInitialDu,
        public readonly int $avance,
    ) {}

    public function resteAPayer(): int
    {
        return $this->arrieres + $this->contributionEnCours + $this->fraisInitialDu;
    }

    public function aJour(): bool
    {
        return $this->arrieres === 0;
    }
}
