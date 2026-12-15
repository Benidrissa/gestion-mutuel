<?php

namespace App\Support;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Models\SiteContent;

/**
 * Textes du site public, saisis par l'administrateur. Les montants peuvent s'écrire avec un
 * champ ({appui}, {frais_par_personne}, {forfait_famille}, {carence}, {delai}) : ils suivent
 * alors les paramètres en vigueur.
 */
class ContenuSite
{
    public static function texte(string $cle, string $defaut = ''): string
    {
        $contenu = SiteContent::texte($cle);

        return self::remplir($contenu?->body ?? $defaut);
    }

    /** Lignes « a | b | c » → tableaux. */
    public static function lignes(string $cle): array
    {
        return array_values(array_filter(array_map(
            fn ($ligne) => array_map('trim', explode('|', $ligne)),
            preg_split('/\R/', self::texte($cle)) ?: [],
        ), fn ($cols) => $cols !== [''] && $cols[0] !== ''));
    }

    public static function remplir(string $texte): string
    {
        $p = app(Parametres::class);

        return strtr($texte, [
            '{appui}' => fcfa($p->entier(Parametre::MontantAppui)),
            '{frais_par_personne}' => fcfa($p->entier(Parametre::FraisParPersonne)),
            '{forfait_famille}' => fcfa($p->entier(Parametre::ForfaitFamille)),
            '{carence}' => $p->entier(Parametre::DureeCarenceMois).' mois',
            '{delai}' => $p->entier(Parametre::DelaiPaiementJours).' jours',
        ]);
    }
}
