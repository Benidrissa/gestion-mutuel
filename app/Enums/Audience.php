<?php

namespace App\Enums;

enum Audience: string
{
    case UnAdherent = 'un_adherent';
    case Actifs = 'actifs';
    case EnRetard = 'en_retard';
    case AppelNonPaye = 'appel_non_paye';
    case EnCarence = 'en_carence';

    public function libelle(): string
    {
        return match ($this) {
            self::UnAdherent => 'Un adhérent',
            self::Actifs => 'Tous les adhérents actifs',
            self::EnRetard => 'Adhérents en retard',
            self::AppelNonPaye => "N'ont pas payé l'appel en cours",
            self::EnCarence => 'Adhérents en carence',
        };
    }
}
