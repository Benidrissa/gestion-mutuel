<?php

namespace App\Domain\Deces;

/**
 * R9 — Bénéficiaire : si la personne décédée est l'adhérent principal, l'ayant droit enregistré
 * à la date du décès ; sinon, l'adhérent principal.
 */
final class Beneficiaire
{
    /** @return array{type: string, nom: string} */
    public static function designer(bool $decedeEstAdherentPrincipal, string $nomAdherent, ?string $nomAyantDroit): array
    {
        if ($decedeEstAdherentPrincipal) {
            return ['type' => 'ayant_droit', 'nom' => $nomAyantDroit ?? 'Ayant droit non enregistré'];
        }

        return ['type' => 'adherent', 'nom' => $nomAdherent];
    }
}
