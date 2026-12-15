<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Gestionnaire = 'gestionnaire';
    case Consultation = 'consultation';
    case Adherent = 'adherent';

    public function libelle(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur principal',
            self::Gestionnaire => 'Gestionnaire',
            self::Consultation => 'Consultation',
            self::Adherent => 'Adhérent principal',
        };
    }

    public function peut(): string
    {
        return match ($this) {
            self::Admin => 'Tout, y compris paramètres, comptes et réinitialisations',
            self::Gestionnaire => 'Adhésions, statuts, décès, paiements, messages',
            self::Consultation => 'Lecture des comptes et des rapports',
            self::Adherent => 'Consulter son espace, changer son code PIN',
        };
    }

    public function estGestion(): bool
    {
        return $this !== self::Adherent;
    }

    /** @return list<self> */
    public static function gestion(): array
    {
        return [self::Admin, self::Gestionnaire, self::Consultation];
    }
}
