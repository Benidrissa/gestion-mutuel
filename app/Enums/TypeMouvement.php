<?php

namespace App\Enums;

enum TypeMouvement: string
{
    case FraisInitial = 'frais_initial';
    case Contribution = 'contribution';
    case Paiement = 'paiement';
    case AnnulationPaiement = 'annulation_paiement';
    case Ajustement = 'ajustement';

    public function libelle(): string
    {
        return match ($this) {
            self::FraisInitial => 'Frais initial',
            self::Contribution => 'Contribution',
            self::Paiement => 'Paiement',
            self::AnnulationPaiement => 'Annulation de paiement',
            self::Ajustement => 'Ajustement',
        };
    }
}
