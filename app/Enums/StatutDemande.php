<?php

namespace App\Enums;

enum StatutDemande: string
{
    case Nouvelle = 'nouvelle';
    case ACompleter = 'a_completer';
    case Validee = 'validee';
    case Refusee = 'refusee';
    case Archivee = 'archivee';

    public function libelle(): string
    {
        return match ($this) {
            self::Nouvelle => 'Nouvelle',
            self::ACompleter => 'À compléter',
            self::Validee => 'Validée',
            self::Refusee => 'Refusée',
            self::Archivee => 'Archivée',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Nouvelle => 'info',
            self::ACompleter => 'warn',
            self::Validee => 'ok',
            self::Refusee, self::Archivee => 'neutre',
        };
    }

    public function estATraiter(): bool
    {
        return $this === self::Nouvelle || $this === self::ACompleter;
    }
}
