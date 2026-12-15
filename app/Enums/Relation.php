<?php

namespace App\Enums;

enum Relation: string
{
    case Principal = 'principal';
    case Conjoint = 'conjoint';
    case Enfant = 'enfant';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Principal => 'Adhérent principal',
            self::Conjoint => 'Conjoint(e)',
            self::Enfant => 'Enfant',
            self::Autre => 'Autre personne',
        };
    }

    public function estFamilleNucleaire(): bool
    {
        return $this === self::Conjoint || $this === self::Enfant;
    }
}
