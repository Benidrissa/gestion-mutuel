<?php

namespace App\Enums;

enum ObjetPaiement: string
{
    case Contribution = 'contribution';
    case Arrieres = 'arrieres';
    case FraisInitial = 'frais_initial';
    case Avance = 'avance';

    public function libelle(): string
    {
        return match ($this) {
            self::Contribution => 'Contribution',
            self::Arrieres => 'Arriérés',
            self::FraisInitial => 'Frais initial',
            self::Avance => 'Avance',
        };
    }
}
