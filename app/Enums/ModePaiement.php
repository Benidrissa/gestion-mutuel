<?php

namespace App\Enums;

enum ModePaiement: string
{
    case Especes = 'especes';
    case MobileMoney = 'mobile_money';
    case Virement = 'virement';

    public function libelle(): string
    {
        return match ($this) {
            self::Especes => 'Espèces',
            self::MobileMoney => 'Mobile money',
            self::Virement => 'Virement',
        };
    }
}
