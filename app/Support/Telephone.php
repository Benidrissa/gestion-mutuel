<?php

namespace App\Support;

/**
 * Numéros de téléphone : stockés au format international normalisé (« +2250700000000 »),
 * pour la limite de demandes par jour, la recherche et le contrôle des doublons.
 */
class Telephone
{
    /** Retourne le numéro normalisé, ou null s'il n'est pas valable. */
    public static function normaliser(?string $saisie): ?string
    {
        if ($saisie === null) {
            return null;
        }
        $brut = preg_replace('/[\s.\-\/()]/u', '', trim($saisie));
        if ($brut === '' || $brut === null) {
            return null;
        }
        if (str_starts_with($brut, '00')) {
            $brut = '+'.substr($brut, 2);
        }
        if (! str_starts_with($brut, '+')) {
            $brut = config('mcsd.indicatif').$brut;
        }
        if (! preg_match('/^\+[1-9]\d{7,14}$/', $brut)) {
            return null;
        }

        return $brut;
    }

    /** « +225 07 00 00 00 00 » : indicatif puis groupes de deux chiffres. */
    public static function afficher(string $numero): string
    {
        [$indicatif, $local] = self::decouper($numero);

        return trim($indicatif.' '.implode(' ', str_split($local, 2)));
    }

    /** « +225 07 •• •• 45 12 » : on garde les 2 premiers et les 4 derniers chiffres. */
    public static function masquer(string $numero): string
    {
        [$indicatif, $local] = self::decouper($numero);
        $groupes = str_split($local, 2);
        $n = count($groupes);
        foreach ($groupes as $i => $g) {
            if ($i > 0 && $i < $n - 2) {
                $groupes[$i] = '••';
            }
        }

        return trim($indicatif.' '.implode(' ', $groupes));
    }

    /** @return array{0: string, 1: string} */
    private static function decouper(string $numero): array
    {
        $indicatif = (string) config('mcsd.indicatif');
        if ($indicatif !== '' && str_starts_with($numero, $indicatif)) {
            return [$indicatif, substr($numero, strlen($indicatif))];
        }
        if (preg_match('/^(\+\d{1,3})(\d{8,})$/', $numero, $m)) {
            return [$m[1], $m[2]];
        }

        return ['', ltrim($numero, '+')];
    }
}
