<?php

namespace App\Services;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Domain\Securite\CodePin;
use App\Enums\TypeMessageAuto;
use App\Models\ActivationToken;
use App\Models\PinResetToken;
use App\Models\RecoveryCode;
use App\Models\User;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

/**
 * Accès : code PIN (06-securite.md 6.1, 6.3), blocages, double vérification TOTP (6.2),
 * liens d'activation et de réinitialisation, codes provisoires.
 * Aucun code PIN, secret, jeton ni code de secours n'est stocké en clair ni journalisé.
 */
class AccesService
{
    public const MESSAGE_NEUTRE = 'Matricule (ou e-mail) ou code PIN incorrect.';

    public const DUREE_ACTIVATION_JOURS = 7;

    public function __construct(private Parametres $parametres, private EmailService $emails) {}

    // ---------------- Connexion ----------------

    /** Compte correspondant à un matricule (ou identifiant de gestion) ou à un e-mail unique. */
    public function trouver(string $identifiant): ?User
    {
        $identifiant = trim($identifiant);
        $user = User::where('login', $identifiant)->first() ?? User::where('login', mb_strtoupper($identifiant))->first();
        if ($user) {
            return $user;
        }
        if (str_contains($identifiant, '@')) {
            $memes = User::where('email', mb_strtolower($identifiant))->get();

            return $memes->count() === 1 ? $memes->first() : null;
        }

        return null;
    }

    /**
     * Vérifie le code PIN. Après [5] essais erronés, accès bloqué [15] minutes ; après [3] blocages
     * successifs, déblocage par l'administrateur seulement. Compteurs remis à zéro après succès.
     * Messages neutres : on ne dit jamais si le matricule existe.
     */
    public function verifierConnexion(?User $user, string $pin): User
    {
        if (! $user || ! $user->is_active || ! $user->aUnCodePin()) {
            throw ValidationException::withMessages(['login' => self::MESSAGE_NEUTRE]);
        }
        if ($user->blocked_by_admin) {
            throw ValidationException::withMessages(['login' => "Accès bloqué après plusieurs blocages successifs. Contactez le gestionnaire pour le débloquer."]);
        }
        if ($user->locked_until && $user->locked_until->isFuture()) {
            throw ValidationException::withMessages(['login' => 'Trop d\'essais erronés. Réessayez dans '.$this->minutesRestantes($user->locked_until).' minutes.']);
        }

        if (! Hash::check($pin, $user->pin_hash)) {
            $this->enregistrerEchec($user);
            $user->refresh();
            if ($user->blocked_by_admin) {
                throw ValidationException::withMessages(['login' => "Accès bloqué après plusieurs blocages successifs. Contactez le gestionnaire pour le débloquer."]);
            }
            if ($user->locked_until && $user->locked_until->isFuture()) {
                throw ValidationException::withMessages(['login' => 'Trop d\'essais erronés : accès bloqué '.$this->parametres->entier(Parametre::DureeBlocageMinutes).' minutes.']);
            }
            throw ValidationException::withMessages(['login' => self::MESSAGE_NEUTRE]);
        }

        if ($user->pin_temporary && $user->pin_expires_at && $user->pin_expires_at->isPast()) {
            throw ValidationException::withMessages(['login' => "Votre code provisoire a expiré. Demandez-en un nouveau au gestionnaire."]);
        }

        $user->forceFill(['failed_attempts' => 0, 'lock_count' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();

        return $user;
    }

    private function enregistrerEchec(User $user): void
    {
        $essais = $user->failed_attempts + 1;
        if ($essais < $this->parametres->entier(Parametre::EssaisAvantBlocage)) {
            $user->forceFill(['failed_attempts' => $essais])->save();

            return;
        }
        $blocages = $user->lock_count + 1;
        $user->forceFill([
            'failed_attempts' => 0,
            'lock_count' => $blocages,
            'locked_until' => now()->addMinutes($this->parametres->entier(Parametre::DureeBlocageMinutes)),
            'blocked_by_admin' => $blocages >= $this->parametres->entier(Parametre::BlocagesAvantAdmin),
        ])->save();
        Journal::enregistrer('acces.bloque', $user, null, ['blocages' => $blocages], null, null);
    }

    private function minutesRestantes(CarbonImmutable $jusqua): int
    {
        return max(1, (int) ceil(now()->diffInSeconds($jusqua) / 60));
    }

    // ---------------- Code PIN ----------------

    public function longueurMin(User $user): int
    {
        return $this->parametres->entier($user->estGestion() ? Parametre::PinLongueurMinGestion : Parametre::PinLongueurMin);
    }

    /** Message d'erreur si le code est refusé, sinon null. */
    public function erreurPin(User $user, string $pin): ?string
    {
        return CodePin::verifier($pin, $this->longueurMin($user), $user->adherent?->birth_date,
            fn (string $p) => $user->pin_hash !== null && Hash::check($p, $user->pin_hash));
    }

    /** Enregistre un code choisi par l'utilisateur ; e-mail de confirmation et notification. */
    public function definirPin(User $user, string $pin, string $origine): void
    {
        if ($erreur = $this->erreurPin($user, $pin)) {
            throw ValidationException::withMessages(['pin' => $erreur]);
        }
        $user->forceFill([
            'pin_hash' => Hash::make($pin),
            'pin_temporary' => false,
            'pin_expires_at' => null,
            'pin_changed_at' => now(),
            'activated_at' => $user->activated_at ?? now(),
            'failed_attempts' => 0, 'lock_count' => 0, 'locked_until' => null, 'blocked_by_admin' => false,
            'provisional_requested_at' => null,
        ])->save();
        Journal::enregistrer('acces.pin_modifie', $user, null, ['origine' => $origine], null, $user->estGestion() ? $user : null);

        if ($user->adherent) {
            app(MessageService::class)->automatique(TypeMessageAuto::CodePinModifie, $user->adherent, ['date_heure' => dateheure_fr(now())]);
        } elseif ($user->email) {
            $this->emails->mettreEnFile($user->email, 'Votre code PIN a été modifié',
                "Bonjour {$user->name},\n\nLe code PIN de votre compte de gestion a été modifié le ".dateheure_fr(now()).". Si vous n'êtes pas l'auteur de ce changement, prévenez tout de suite l'administrateur.",
                EmailService::PRIORITE_URGENT);
        }
    }

    /**
     * Code provisoire (administrateur, après vérification de l'identité) : valable [48] heures,
     * à changer à la première connexion. Retourné une seule fois pour être remis en main propre.
     */
    public function genererCodeProvisoire(User $cible, User $admin, bool $parEmail = false): string
    {
        $this->exigerDroitAcces($cible, $admin);
        do {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (CodePin::verifier($code, 6) !== null);

        $heures = $this->parametres->entier(Parametre::DureeCodeProvisoireHeures);
        $cible->forceFill([
            'pin_hash' => Hash::make($code), 'pin_temporary' => true, 'pin_expires_at' => now()->addHours($heures),
            'failed_attempts' => 0, 'lock_count' => 0, 'locked_until' => null, 'blocked_by_admin' => false,
            'provisional_requested_at' => null,
        ])->save();
        Journal::enregistrer('acces.code_provisoire', $cible, null, ['valable_heures' => $heures, 'par_email' => $parEmail], null, $admin);

        if ($parEmail && $cible->email) {
            $this->emails->mettreEnFile($cible->email, 'Votre code PIN provisoire',
                "Bonjour {$cible->name},\n\nVotre code PIN provisoire est : {$code}\nIdentifiant : {$cible->login}\n\nIl est valable {$heures} heures. Vous devrez choisir votre propre code PIN à la première connexion.",
                EmailService::PRIORITE_URGENT);
        }

        return $code;
    }

    public function debloquer(User $cible, User $admin): void
    {
        $this->exigerDroitAcces($cible, $admin);
        $cible->forceFill(['failed_attempts' => 0, 'lock_count' => 0, 'locked_until' => null, 'blocked_by_admin' => false])->save();
        Journal::enregistrer('acces.debloque', $cible, null, null, null, $admin);
    }

    // ---------------- Liens par e-mail ----------------

    public function envoyerActivation(User $user, ?User $par): void
    {
        if (! $user->email) {
            throw ValidationException::withMessages(['email' => "Cet adhérent n'a pas d'adresse e-mail : générez-lui un code provisoire (Accès en ligne) et remettez-le en main propre."]);
        }
        $jeton = $this->creerJeton(ActivationToken::class, $user, now()->addDays(self::DUREE_ACTIVATION_JOURS));
        $this->emails->mettreEnFile($user->email, 'Activez votre espace membre MCSD',
            "Bonjour {$user->name},\n\nVotre identifiant de connexion est votre matricule : {$user->login}.\n\n"
            ."Pour choisir votre code PIN, ouvrez ce lien (valable ".self::DUREE_ACTIVATION_JOURS." jours) :\n".route('activation', $jeton)."\n\n"
            .'Personne ne vous demandera jamais votre code PIN, pas même le gestionnaire.',
            EmailService::PRIORITE_URGENT);
        Journal::enregistrer('acces.activation_envoyee', $user, null, null, null, $par);
    }

    /** Même réponse que le compte existe ou non (le contrôleur affiche toujours le même message). */
    public function demanderReinitialisation(string $identifiant, ?string $ip): void
    {
        $user = $this->trouver($identifiant);
        if (! $user || ! $user->email || ! $user->is_active) {
            return;
        }
        $minutes = $this->parametres->entier(Parametre::DureeLienMinutes);
        $jeton = $this->creerJeton(PinResetToken::class, $user, now()->addMinutes($minutes), $ip);
        $this->emails->mettreEnFile($user->email, 'Votre lien pour choisir un nouveau code PIN',
            "Bonjour {$user->name},\n\nPour choisir un nouveau code PIN, ouvrez ce lien (valable {$minutes} minutes, une seule fois) :\n"
            .route('pin.reinitialiser', $jeton)."\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail : votre code actuel reste valable.",
            EmailService::PRIORITE_URGENT);
    }

    /** @param class-string<ActivationToken|PinResetToken> $classe */
    public function jetonValable(string $classe, string $jeton): ActivationToken|PinResetToken|null
    {
        $ligne = $classe::where('token_hash', hash('sha256', $jeton))->first();

        return $ligne && $ligne->estValable() ? $ligne : null;
    }

    public function utiliserJeton(ActivationToken|PinResetToken $ligne, string $pin): User
    {
        return DB::transaction(function () use ($ligne, $pin) {
            $user = $ligne->user;
            $this->definirPin($user, $pin, $ligne instanceof ActivationToken ? 'activation' : 'lien');
            $ligne->update(['used_at' => now()]);
            $classe = get_class($ligne);
            $classe::where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);

            return $user;
        });
    }

    /** @param class-string<ActivationToken|PinResetToken> $classe */
    private function creerJeton(string $classe, User $user, CarbonImmutable $expire, ?string $ip = null): string
    {
        $jeton = Str::random(48);
        $classe::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $jeton),
            'expires_at' => $expire,
            'requested_ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
        ]);

        return $jeton;
    }

    // ---------------- Double vérification (TOTP) ----------------

    public function nouveauSecret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    public function urlTotp(User $user, string $secret): string
    {
        return (new Google2FA)->getQRCodeUrl(config('mcsd.sigle'), $user->login, $secret);
    }

    /** Active la double vérification après confirmation par un code. Retourne les 8 codes de secours. */
    public function activerTotp(User $user, string $secret, string $code): array
    {
        // Avec un pas précédent (0), google2fa retourne le pas du code accepté : il sert contre le rejeu.
        $pas = (new Google2FA)->verifyKeyNewer($secret, $this->nettoyer($code), 0, 1);
        if ($pas === false) {
            throw ValidationException::withMessages(['code' => "Code incorrect. Vérifiez l'heure de votre téléphone et saisissez le code affiché maintenant."]);
        }

        return DB::transaction(function () use ($user, $secret, $pas) {
            $user->forceFill(['totp_secret' => $secret, 'totp_enabled_at' => now(), 'totp_last_step' => (int) $pas])->save();
            Journal::enregistrer('acces.totp_active', $user, null, null, null, $user);

            return $this->nouveauxCodesSecours($user);
        });
    }

    public function verifierTotp(User $user, string $code): bool
    {
        $pas = (new Google2FA)->verifyKeyNewer($user->totp_secret, $this->nettoyer($code), (int) $user->totp_last_step, 1);
        if ($pas === false) {
            return false; // code faux, ou déjà utilisé (rejeu)
        }
        $user->forceFill(['totp_last_step' => (int) $pas])->save();

        return true;
    }

    public function utiliserCodeSecours(User $user, string $code): bool
    {
        $code = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $code));
        foreach ($user->recoveryCodes()->whereNull('used_at')->get() as $ligne) {
            if (Hash::check($code, $ligne->code_hash)) {
                $ligne->update(['used_at' => now()]);
                Journal::enregistrer('acces.code_secours_utilise', $user, null, ['restants' => $user->recoveryCodes()->whereNull('used_at')->count()], null, $user);

                return true;
            }
        }

        return false;
    }

    /** @return list<string> codes en clair, affichés une seule fois */
    public function nouveauxCodesSecours(User $user): array
    {
        $user->recoveryCodes()->delete();
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $brut = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            $codes[] = substr($brut, 0, 4).'-'.substr($brut, 4);
            RecoveryCode::create(['user_id' => $user->id, 'code_hash' => Hash::make($brut)]);
        }

        return $codes;
    }

    /** L'administrateur ne réinitialise pas sa propre double vérification (commande serveur de secours). */
    public function reinitialiserTotp(User $cible, ?User $admin): void
    {
        if ($admin) {
            $this->exigerAdmin($admin);
            if ($admin->id === $cible->id) {
                throw ValidationException::withMessages(['totp' => 'Vous ne pouvez pas réinitialiser votre propre double vérification. Utilisez la commande de secours sur le serveur.']);
            }
        }
        DB::transaction(function () use ($cible, $admin) {
            $cible->forceFill(['totp_secret' => null, 'totp_enabled_at' => null, 'totp_last_step' => null])->save();
            $cible->recoveryCodes()->delete();
            Journal::enregistrer('acces.totp_reinitialise', $cible, null, null, $admin ? null : 'Commande serveur de secours', $admin);
        });
    }

    /**
     * Code provisoire et déblocage : pour un adhérent, gestionnaire ou administrateur ; pour un
     * compte de gestion, administrateur seulement.
     */
    private function exigerDroitAcces(User $cible, User $par): void
    {
        $permis = $cible->estAdherent() ? $par->peutSaisir() : $par->estAdmin();
        if (! $permis) {
            throw ValidationException::withMessages(['acces' => $cible->estAdherent()
                ? "Action réservée au gestionnaire et à l'administrateur principal."
                : "Action réservée à l'administrateur principal."]);
        }
    }

    private function exigerAdmin(User $admin): void
    {
        if (! $admin->estAdmin()) {
            throw ValidationException::withMessages(['acces' => "Action réservée à l'administrateur principal."]);
        }
    }

    private function nettoyer(string $code): string
    {
        return preg_replace('/\D/', '', $code);
    }
}
