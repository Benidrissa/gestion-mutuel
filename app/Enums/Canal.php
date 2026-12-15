<?php

namespace App\Enums;

enum Canal: string
{
    case Espace = 'espace';
    case EspaceEmail = 'espace_email';

    public function libelle(): string
    {
        return $this === self::Espace ? 'Espace membre seulement' : 'Espace membre + e-mail';
    }

    public function court(): string
    {
        return $this === self::Espace ? 'Espace' : 'Espace + e-mail';
    }
}
