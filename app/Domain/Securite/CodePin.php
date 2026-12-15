<?php

namespace App\Domain\Securite;

use Carbon\CarbonInterface;

/**
 * Règles du code PIN (06-securite.md, 6.1) : au moins [4] chiffres ; refusés : chiffres tous
 * identiques, suites croissantes ou décroissantes (0000, 1234, 4321…), date de naissance
 * (jjmm, mmaa, aaaa, jjmmaa, jjmmaaaa), ancien code.
 */
final class CodePin
{
    /** Retourne le message d'erreur, ou null si le code est accepté. */
    public static function verifier(string $pin, int $longueurMin, ?CarbonInterface $naissance = null, ?callable $estAncien = null): ?string
    {
        if (! preg_match('/^\d+$/', $pin)) {
            return 'Le code PIN ne doit contenir que des chiffres.';
        }
        if (strlen($pin) < $longueurMin) {
            return "Le code PIN doit contenir au moins {$longueurMin} chiffres.";
        }
        if (strlen($pin) > 12) {
            return 'Le code PIN ne peut pas dépasser 12 chiffres.';
        }
        if (count(array_unique(str_split($pin))) === 1) {
            return 'Ce code est trop simple : évitez les chiffres tous identiques (0000, 1111…).';
        }
        if (self::estSuite($pin)) {
            return 'Ce code est trop simple : évitez les suites (1234, 4321, 2345…).';
        }
        if ($naissance !== null && in_array($pin, self::formesDate($naissance), true)) {
            return 'Ce code ressemble à votre date de naissance : choisissez-en un autre.';
        }
        if ($estAncien !== null && $estAncien($pin)) {
            return "Choisissez un code différent de l'ancien.";
        }

        return null;
    }

    private static function estSuite(string $pin): bool
    {
        $chiffres = array_map('intval', str_split($pin));
        $monte = true;
        $descend = true;
        for ($i = 1; $i < count($chiffres); $i++) {
            $monte = $monte && $chiffres[$i] === ($chiffres[$i - 1] + 1) % 10;
            $descend = $descend && $chiffres[$i] === ($chiffres[$i - 1] + 9) % 10;
        }

        return $monte || $descend;
    }

    /** @return list<string> */
    private static function formesDate(CarbonInterface $d): array
    {
        return [
            $d->format('dm'), $d->format('my'), $d->format('Y'), $d->format('dmy'), $d->format('dmY'),
            $d->format('md'), $d->format('ymd'), $d->format('Ymd'), $d->format('mY'), $d->format('ym'),
        ];
    }
}
