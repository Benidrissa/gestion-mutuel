<?php

namespace App\Policies;

use App\Models\Adherent;
use App\Models\User;

/**
 * Droits sur un adhérent : tous les comptes de gestion lisent la fiche ; le gestionnaire crée les
 * adhésions ; gestionnaire et administrateur modifient la fiche et l'accès en ligne ; l'adhérent
 * ne voit que lui.
 */
class AdherentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->estGestion();
    }

    public function view(User $user, Adherent $adherent): bool
    {
        return $user->estGestion() || $user->adherent_id === $adherent->id;
    }

    /** Nouvelle adhésion : gestionnaire seulement. */
    public function create(User $user): bool
    {
        return $user->estGestionnaire();
    }

    /** Fiche (téléphones, personnes, statut, ayant droit) : gestionnaire et administrateur. */
    public function update(User $user, Adherent $adherent): bool
    {
        return $user->peutSaisir();
    }

    public function export(User $user): bool
    {
        return $user->estAdmin();
    }

    /** Accès en ligne (code provisoire, déblocage) : gestionnaire et administrateur. */
    public function gererAcces(User $user, Adherent $adherent): bool
    {
        return $user->peutSaisir();
    }
}
