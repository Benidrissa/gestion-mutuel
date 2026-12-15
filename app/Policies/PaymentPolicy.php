<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/** Paiements : le gestionnaire seul les enregistre et les annule ; la consultation les lit. */
class PaymentPolicy
{
    /** Un reçu : gestionnaire, consultation, ou l'adhérent concerné seulement. */
    public function view(User $user, Payment $payment): bool
    {
        return ($user->estGestion() && ! $user->estAdmin())
            || ($user->adherent_id !== null && $user->adherent_id === $payment->adherent_id);
    }

    public function create(User $user): bool
    {
        return $user->estGestionnaire();
    }

    /** Annulation : gestionnaire, motif obligatoire, inscrite au journal. */
    public function cancel(User $user, Payment $payment): bool
    {
        return $user->estGestionnaire() && ! $payment->estAnnule();
    }
}
