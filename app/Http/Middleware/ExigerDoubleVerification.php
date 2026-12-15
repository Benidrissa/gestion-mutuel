<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comptes de gestion : aucune page sans double vérification activée ET validée dans la session
 * (06-securite.md, 6.2).
 */
class ExigerDoubleVerification
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->estGestion() && (! $user->totpActive() || $request->session()->get('totp_verifie') !== $user->id)) {
            return redirect()->guest(route('totp'));
        }

        return $next($request);
    }
}
