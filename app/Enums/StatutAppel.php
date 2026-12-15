<?php

namespace App\Enums;

enum StatutAppel: string
{
    case EnCours = 'en_cours';
    case Clos = 'clos';

    public function libelle(): string
    {
        return $this === self::EnCours ? 'En cours' : 'Clôturé';
    }

    public function badge(): string
    {
        return $this === self::EnCours ? 'warn' : 'ok';
    }
}
