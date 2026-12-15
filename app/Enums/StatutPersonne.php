<?php

namespace App\Enums;

enum StatutPersonne: string
{
    case Active = 'active';
    case Decedee = 'decedee';
    case Retiree = 'retiree';

    public function libelle(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Decedee => 'Décédé',
            self::Retiree => 'Retiré',
        };
    }

    public function badge(): string
    {
        return $this === self::Active ? 'ok' : 'neutre';
    }
}
