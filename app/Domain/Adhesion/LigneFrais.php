<?php

namespace App\Domain\Adhesion;

/** Une ligne du frais initial : l'adhérent principal, le forfait famille, ou une autre personne. */
final class LigneFrais
{
    public const ADHERENT = 'adherent';
    public const FORFAIT = 'forfait';
    public const PERSONNE = 'personne';

    public function __construct(
        public readonly string $type,
        public readonly string $libelle,
        public readonly int $montant,
        public readonly int $positions,
        public readonly ?int $indexAutre = null,
    ) {}
}
