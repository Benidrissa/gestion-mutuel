<?php

namespace App\Domain\Messages;

/**
 * Remplace les champs personnalisés d'un message : {nom}, {reste_a_payer}, {date_limite},
 * {solde}, {arrieres}, {avance}… Un champ inconnu reste tel quel (visible dans l'aperçu).
 */
final class Gabarit
{
    public const CHAMPS = ['nom', 'matricule', 'reste_a_payer', 'date_limite', 'solde', 'arrieres', 'avance'];

    /** @param array<string, string|int> $valeurs */
    public static function remplir(string $texte, array $valeurs): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', function (array $m) use ($valeurs) {
            return array_key_exists($m[1], $valeurs) ? (string) $valeurs[$m[1]] : $m[0];
        }, $texte);
    }
}
