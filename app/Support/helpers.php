<?php

use App\Support\Telephone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/*
 * Formats d'affichage : montants « 5 000 F » (F CFA, sans décimales), dates « jj/mm/aaaa ».
 * Espaces insécables (U+00A0) comme dans la maquette ; signe moins typographique (U+2212).
 */

if (! function_exists('fcfa')) {
    function fcfa(?int $montant): string
    {
        if ($montant === null) {
            return '—';
        }
        $signe = $montant < 0 ? "\u{2212}" : '';

        return $signe.number_format(abs($montant), 0, '', "\u{00A0}")."\u{00A0}F";
    }
}

if (! function_exists('nombre')) {
    function nombre(int $n): string
    {
        return number_format($n, 0, '', "\u{00A0}");
    }
}

if (! function_exists('date_fr')) {
    function date_fr(CarbonInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        return ($date instanceof CarbonInterface ? $date : CarbonImmutable::parse($date))->format('d/m/Y');
    }
}

if (! function_exists('dateheure_fr')) {
    function dateheure_fr(CarbonInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }
        $d = $date instanceof CarbonInterface ? $date : CarbonImmutable::parse($date);

        return $d->format('d/m/Y').' à '.$d->format('H').' h '.$d->format('i');
    }
}

if (! function_exists('tel')) {
    /** Numéro complet, pour les comptes de gestion : « +225 07 00 00 00 00 ». */
    function tel(?string $numero): string
    {
        return $numero ? Telephone::afficher($numero) : '—';
    }
}

if (! function_exists('tel_masque')) {
    /** Numéro en partie masqué, pour l'espace adhérent : « +225 07 •• •• 45 12 ». */
    function tel_masque(?string $numero): string
    {
        return $numero ? Telephone::masquer($numero) : '—';
    }
}

if (! function_exists('pluriel')) {
    function pluriel(int $n, string $singulier, ?string $pluriel = null): string
    {
        return nombre($n).' '.($n > 1 ? ($pluriel ?? $singulier.'s') : $singulier);
    }
}

if (! function_exists('asset_v')) {
    /** Lien vers un fichier de public/ avec sa date de modification, pour vider le cache du navigateur. */
    function asset_v(string $chemin): string
    {
        $fichier = public_path($chemin);

        return asset($chemin).(is_file($fichier) ? '?v='.filemtime($fichier) : '');
    }
}
