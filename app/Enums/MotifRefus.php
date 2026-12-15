<?php

namespace App\Enums;

enum MotifRefus: string
{
    case Doublon = 'doublon';
    case Inverifiable = 'inverifiable';
    case NonSerieuse = 'non_serieuse';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Doublon => "Doublon d'une adhésion existante",
            self::Inverifiable => 'Informations impossibles à vérifier',
            self::NonSerieuse => 'Demande non sérieuse',
            self::Autre => 'Autre',
        };
    }
}
