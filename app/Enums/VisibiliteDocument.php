<?php

namespace App\Enums;

/** Qui peut télécharger un document déposé par l'administrateur. */
enum VisibiliteDocument: string
{
    case Public = 'public';
    case Adherents = 'adherents';
    case Retire = 'retire';

    public function libelle(): string
    {
        return match ($this) {
            self::Public => 'Tout le monde (site public)',
            self::Adherents => 'Les adhérents connectés',
            self::Retire => 'Personne (document retiré)',
        };
    }

    public function court(): string
    {
        return match ($this) {
            self::Public => 'Site public',
            self::Adherents => 'Adhérents',
            self::Retire => 'Retiré',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Public => 'ok',
            self::Adherents => 'info',
            self::Retire => 'neutre',
        };
    }

    /** Visibilités qu'un adhérent connecté peut télécharger. */
    public static function pourAdherents(): array
    {
        return [self::Public->value, self::Adherents->value];
    }
}
