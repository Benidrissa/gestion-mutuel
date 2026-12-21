<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccesService;
use App\Services\AppareilService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Une seule page de connexion : matricule (ou e-mail) et code PIN. Les comptes de gestion passent
 * ensuite par la double vérification ; un code provisoire doit être changé tout de suite.
 * Avec « Rester connecté sur cet appareil », l'appareil est mémorisé une fois la connexion
 * complète (middleware ReconnaitreAppareil) : les codes ne lui sont plus demandés.
 */
class ConnexionController extends Controller
{
    public function create(): View
    {
        return view('auth.connexion');
    }

    public function store(Request $request, AccesService $acces, Parametres $parametres): RedirectResponse
    {
        $donnees = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'pin' => ['required', 'string', 'max:20'],
            'rester_connecte' => ['nullable', 'boolean'],
        ]);

        // Même limite pour un identifiant qui n'existe pas : la réponse ne trahit pas son existence.
        $cle = 'pin:'.sha1(mb_strtolower(trim($donnees['login'])));
        $essais = $parametres->entier(Parametre::EssaisAvantBlocage);
        $minutes = $parametres->entier(Parametre::DureeBlocageMinutes);
        if (RateLimiter::tooManyAttempts($cle, $essais)) {
            throw ValidationException::withMessages(['login' => 'Trop d\'essais erronés. Réessayez dans '.max(1, (int) ceil(RateLimiter::availableIn($cle) / 60)).' minutes.']);
        }

        $user = $acces->trouver($donnees['login']);
        try {
            $user = $acces->verifierConnexion($user, $donnees['pin']);
        } catch (ValidationException $e) {
            RateLimiter::hit($cle, $minutes * 60);
            throw $e;
        }
        RateLimiter::clear($cle);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(['totp_verifie', AppareilService::CLE_SESSION, AppareilService::CLE_DEMANDE]);
        if ($donnees['rester_connecte'] ?? false) {
            $request->session()->put(AppareilService::CLE_DEMANDE, true);
        }

        return $this->destination($user);
    }

    /** Se déconnecter fait oublier l'appareil : les codes seront redemandés à la prochaine connexion. */
    public function destroy(Request $request, AppareilService $appareils): RedirectResponse
    {
        $appareils->oublierCourant($request->user(), $request->session()->get(AppareilService::CLE_SESSION), $request->cookie(AppareilService::COOKIE));
        Cookie::queue($appareils->cookieEfface());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('connexion')->with('ok', 'Vous êtes déconnecté.');
    }

    public static function destination(User $user): RedirectResponse
    {
        if ($user->pin_temporary) {
            return redirect()->route('pin.changer');
        }

        return $user->estGestion() ? redirect()->route('totp') : redirect()->intended(route('espace.accueil'));
    }
}
