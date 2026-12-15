<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    /** Un reçu : la gestion, ou l'adhérent concerné seulement. */
    public function view(User $user, Payment $payment): bool
    {
        return $user->estGestion() || ($user->adherent_id !== null && $user->adherent_id === $payment->adherent_id);
    }

    public function create(User $user): bool
    {
        return $user->peutSaisir();
    }

    /** Annulation : administrateur principal seulement, avec motif. */
    public function cancel(User $user, Payment $payment): bool
    {
        return $user->estAdmin() && ! $payment->estAnnule();
    }
}
