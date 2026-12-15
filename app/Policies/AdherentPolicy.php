<?php

namespace App\Policies;

use App\Models\Adherent;
use App\Models\User;

/** Droits sur un adhérent : la gestion lit tout ; admin et gestionnaire saisissent ; l'adhérent ne voit que lui. */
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

    public function create(User $user): bool
    {
        return $user->peutSaisir();
    }

    public function update(User $user, Adherent $adherent): bool
    {
        return $user->peutSaisir();
    }

    public function export(User $user): bool
    {
        return $user->estAdmin();
    }

    public function gererAcces(User $user, Adherent $adherent): bool
    {
        return $user->estAdmin();
    }
}
