<?php

namespace App\Http\Middleware;

use App\Services\AppareilService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Appareils mémorisés (06-securite.md, 6.1), sur toutes les pages du site :
 * - visiteur dont l'appareil est mémorisé : la session se rouvre, sans code PIN ni double vérification ;
 * - session ouverte depuis un appareil oublié entre-temps (code PIN changé, compte fermé, délai
 *   dépassé) : elle se ferme tout de suite ;
 * - connexion complète avec « Rester connecté sur cet appareil » : l'appareil est mémorisé.
 */
class ReconnaitreAppareil
{
    public function __construct(private AppareilService $appareils) {}

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $user = $request->user();

        if ($user === null) {
            $this->rouvrir($request);
        } elseif (($id = $session->get(AppareilService::CLE_SESSION)) !== null) {
            $appareil = $this->appareils->deLaSession($id, $user);
            if ($appareil === null) {
                Auth::logout();
                $session->invalidate();
                $session->regenerateToken();
                Cookie::queue($this->appareils->cookieEfface());

                return redirect()->route('connexion')->with('erreur', 'Votre session sur cet appareil a été fermée. Reconnectez-vous avec votre code PIN.');
            }
            $this->appareils->noterVisite($appareil);
        }

        $reponse = $next($request);

        $user = Auth::user();
        if ($user && $session->get(AppareilService::CLE_DEMANDE) && $this->appareils->connexionComplete($user, $session)) {
            [$appareil, $valeur] = $this->appareils->memoriser($user);
            $session->forget(AppareilService::CLE_DEMANDE);
            $session->put(AppareilService::CLE_SESSION, $appareil->id);
            Cookie::queue($this->appareils->cookie($valeur));
        }

        return $reponse;
    }

    private function rouvrir(Request $request): void
    {
        $valeur = $request->cookie(AppareilService::COOKIE);
        if ($valeur === null) {
            return;
        }
        $appareil = $this->appareils->trouver($valeur);
        if ($appareil === null) {
            Cookie::queue($this->appareils->cookieEfface());

            return;
        }

        Auth::login($appareil->user);
        $session = $request->session();
        $session->put(AppareilService::CLE_SESSION, $appareil->id);
        if ($appareil->user->estGestion()) {
            // L'appareil n'a été mémorisé qu'après la double vérification.
            $session->put('totp_verifie', $appareil->user->id);
        }
        $this->appareils->noterVisite($appareil);
        Cookie::queue($this->appareils->cookie($valeur));
    }
}
