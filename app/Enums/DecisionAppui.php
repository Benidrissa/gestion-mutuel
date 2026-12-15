<?php

namespace App\Enums;

enum DecisionAppui: string
{
    case Eligible = 'eligible';
    case EnAttente = 'en_attente';
    case AccordeParAdmin = 'accorde_par_admin';
    case Refuse = 'refuse';

    public function libelle(): string
    {
        return match ($this) {
            self::Eligible => 'Appui dû',
            self::EnAttente => 'En attente de décision',
            self::AccordeParAdmin => "Accordé par l'administrateur",
            self::Refuse => 'Refusé',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Eligible, self::AccordeParAdmin => 'ok',
            self::EnAttente => 'warn',
            self::Refuse => 'neutre',
        };
    }

    public function appuiDu(): bool
    {
        return $this === self::Eligible || $this === self::AccordeParAdmin;
    }
}
