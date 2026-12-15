<?php

namespace App\Enums;

enum StatutAdherent: string
{
    case FraisInitialDu = 'frais_initial_du';
    case EnCarence = 'en_carence';
    case Actif = 'actif';
    case Suspendu = 'suspendu';
    case Decede = 'decede';
    case Parti = 'parti';

    public function libelle(): string
    {
        return match ($this) {
            self::FraisInitialDu => 'Frais initial dû',
            self::EnCarence => 'En carence',
            self::Actif => 'Actif',
            self::Suspendu => 'Suspendu',
            self::Decede => 'Décédé',
            self::Parti => 'Parti',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Actif => 'ok',
            self::EnCarence => 'info',
            self::FraisInitialDu => 'warn',
            self::Suspendu => 'alert',
            self::Decede, self::Parti => 'neutre',
        };
    }

    /** Statuts qu'un compte de gestion peut appliquer à la main (R10). */
    public static function manuels(): array
    {
        return [self::Actif, self::Decede, self::Parti, self::Suspendu];
    }

    /** L'adhérent fait encore partie de la mutuelle (chiffres clés publics). */
    public function estMembre(): bool
    {
        return ! in_array($this, [self::Decede, self::Parti], true);
    }
}
