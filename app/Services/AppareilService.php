<?php

namespace App\Services;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Models\KnownDevice;
use App\Models\User;
use App\Support\Journal;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as CookieHttp;

/**
 * Appareils mémorisés (06-securite.md, 6.1) : le code PIN, et le code de double vérification pour
 * la gestion, ne sont demandés qu'à la première connexion sur un appareil. Ensuite, un cookie
 * propre à l'appareil rouvre la session sans rien demander.
 *
 * - Le cookie porte un jeton tiré au hasard ; la base n'en garde que l'empreinte (SHA-256).
 * - L'appareil n'est mémorisé qu'après une connexion complète : code PIN définitif, et double
 *   vérification faite pour un compte de gestion.
 * - Il est oublié à la déconnexion, après [90] jours sans visite (paramètre), et dès que le code
 *   PIN ou la double vérification du compte change ou que le compte est fermé (User::booted).
 */
class AppareilService
{
    public const COOKIE = 'mcsd_appareil';

    /** Session ouverte depuis un appareil mémorisé : identifiant de l'appareil. */
    public const CLE_SESSION = 'appareil_id';

    /** Case « Rester connecté » cochée à la connexion, en attente de la connexion complète. */
    public const CLE_DEMANDE = 'appareil_a_memoriser';

    /** Les navigateurs ne gardent pas un cookie plus de 400 jours. */
    private const JOURS_MAX_COOKIE = 400;

    public function __construct(private Parametres $parametres) {}

    /** Nombre de jours sans visite après lesquels un appareil est oublié. */
    public function dureeJours(): int
    {
        return $this->parametres->entier(Parametre::DureeAppareilMemoriseJours);
    }

    /** Code PIN définitif, et double vérification faite pour un compte de gestion. */
    public function connexionComplete(User $user, Session $session): bool
    {
        if ($user->pin_temporary) {
            return false;
        }

        return ! $user->estGestion() || ($user->totpActive() && $session->get('totp_verifie') === $user->id);
    }

    /**
     * Mémorise l'appareil de la session en cours.
     *
     * @return array{0: KnownDevice, 1: string} l'appareil et la valeur à déposer dans son cookie
     */
    public function memoriser(User $user): array
    {
        $jeton = Str::random(64);
        $appareil = KnownDevice::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $jeton),
            'last_used_at' => now(),
        ]);
        Journal::enregistrer('acces.appareil_memorise', $user, null,
            ['appareils' => KnownDevice::where('user_id', $user->id)->count()], null, $user->estGestion() ? $user : null);

        return [$appareil, $appareil->id.'|'.$jeton];
    }

    /** Appareil désigné par la valeur d'un cookie, s'il est toujours valable. */
    public function trouver(mixed $valeur): ?KnownDevice
    {
        if (! is_string($valeur) || ! preg_match('/^(\d{1,18})\|([A-Za-z0-9]{64})$/', $valeur, $m)) {
            return null;
        }
        $appareil = KnownDevice::with('user')->find((int) $m[1]);
        if (! $appareil || ! hash_equals($appareil->token_hash, hash('sha256', $m[2]))) {
            return null;
        }

        return $this->valable($appareil) ? $appareil : null;
    }

    /** Appareil auquel une session est liée, s'il est toujours valable pour ce compte. */
    public function deLaSession(int|string $id, User $user): ?KnownDevice
    {
        $appareil = KnownDevice::find((int) $id);
        if (! $appareil || $appareil->user_id !== $user->id) {
            return null;
        }

        return $this->valable($appareil->setRelation('user', $user)) ? $appareil : null;
    }

    /**
     * Utilisé dans le délai, compte ouvert, code PIN définitif ; pour la gestion, double
     * vérification toujours active.
     */
    public function valable(KnownDevice $appareil): bool
    {
        $user = $appareil->user;
        if (! $user || ! $user->is_active || $user->pin_temporary || ! $user->aUnCodePin()) {
            return false;
        }
        if ($user->estGestion() && ! $user->totpActive()) {
            return false;
        }

        return $appareil->last_used_at->greaterThanOrEqualTo(now()->subDays($this->dureeJours()));
    }

    /** Note la visite : le délai d'oubli repart de zéro (une écriture par heure au plus). */
    public function noterVisite(KnownDevice $appareil): void
    {
        if ($appareil->last_used_at->lessThan(now()->subHour())) {
            $appareil->update(['last_used_at' => now()]);
        }
    }

    /** Déconnexion : oublie l'appareil auquel la session est liée et celui que désigne le cookie. */
    public function oublierCourant(User $user, mixed $idSession, mixed $cookie): void
    {
        if ($idSession !== null) {
            KnownDevice::whereKey((int) $idSession)->where('user_id', $user->id)->delete();
        }
        $this->trouver($cookie)?->delete();
    }

    /** Appareils restés sans visite plus longtemps que le délai (tâche quotidienne). */
    public function purger(): int
    {
        return KnownDevice::where('last_used_at', '<', now()->subDays($this->dureeJours()))->delete();
    }

    /** Cookie de l'appareil : réglages du cookie de session (Secure, HttpOnly, SameSite), chiffré par Laravel. */
    public function cookie(string $valeur): CookieHttp
    {
        return Cookie::make(self::COOKIE, $valeur, min($this->dureeJours(), self::JOURS_MAX_COOKIE) * 24 * 60);
    }

    public function cookieEfface(): CookieHttp
    {
        return Cookie::forget(self::COOKIE);
    }
}
