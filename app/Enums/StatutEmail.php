<?php

namespace App\Enums;

enum StatutEmail: string
{
    case SansEmail = 'sans_email';
    case AEnvoyer = 'a_envoyer';
    case Envoye = 'envoye';
    case Echec = 'echec';

    public function libelle(): string
    {
        return match ($this) {
            self::SansEmail => 'Sans e-mail',
            self::AEnvoyer => 'À envoyer',
            self::Envoye => 'Envoyé',
            self::Echec => 'Échec',
        };
    }
}
