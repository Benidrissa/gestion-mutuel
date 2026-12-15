<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve un espace à un groupe de rôles : « gestion » (admin, gestionnaire, consultation) ou
 * « adherent ». Un compte désactivé est déconnecté.
 */
class ExigerRole
{
    public function handle(Request $request, Closure $next, string $groupe): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            Auth::logout();

            return redirect()->route('connexion')->with('erreur', 'Votre accès est fermé. Contactez le gestionnaire.');
        }
        $autorise = $groupe === 'gestion' ? $user->estGestion() : $user->estAdherent();
        abort_unless($autorise, 403, "Cette page n'est pas accessible avec votre compte.");

        return $next($request);
    }
}
