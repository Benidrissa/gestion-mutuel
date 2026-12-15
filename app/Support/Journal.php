<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Journal des saisies : qui, quand, quoi, avant, après.
 *
 * - Les modèles qui utilisent le trait Journalise sont journalisés automatiquement quand un
 *   compte de gestion les crée, les modifie ou les supprime.
 * - Journal::avec() ouvre un contexte (action métier + motif) : les saisies faites dedans sont
 *   journalisées même sans compte de gestion connecté (tâches planifiées), avec le motif.
 * - Journal::enregistrer() inscrit une action métier explicite (paiement annulé, export…).
 *
 * Aucun code PIN, secret, jeton ou code de secours n'est jamais écrit au journal.
 */
class Journal
{
    public const CHAMPS_SECRETS = [
        'pin_hash', 'totp_secret', 'totp_last_step', 'remember_token', 'token_hash', 'code_hash', 'password',
    ];

    private const CHAMPS_IGNORES = ['created_at', 'updated_at'];

    /** @var list<array{action: string, motif: ?string}> */
    private static array $contextes = [];

    private static int $silence = 0;

    public static function enregistrer(string $action, ?Model $sujet = null, ?array $avant = null, ?array $apres = null, ?string $motif = null, ?User $par = null): ?AuditLog
    {
        if (self::$silence > 0) {
            return null;
        }
        $par ??= self::acteur();

        return AuditLog::create([
            'user_id' => $par?->id,
            'action' => $action,
            'subject_type' => $sujet ? self::nomSujet($sujet) : null,
            'subject_id' => $sujet?->getKey(),
            'old_values' => $avant === null ? null : self::nettoyer($avant),
            'new_values' => $apres === null ? null : self::nettoyer($apres),
            'reason' => $motif ?? self::contexteCourant()['motif'] ?? null,
            'ip_hash' => self::ipHash(),
            'created_at' => now(),
        ]);
    }

    /**
     * Exécute $fn dans un contexte d'action métier : chaque enregistrement créé, modifié ou
     * supprimé dedans est journalisé (avant / après) avec le motif, même lancé par une tâche
     * planifiée. L'action métier elle-même s'inscrit avec Journal::enregistrer().
     */
    public static function avec(string $action, ?string $motif, Closure $fn): mixed
    {
        self::$contextes[] = ['action' => $action, 'motif' => $motif];
        try {
            return $fn();
        } finally {
            array_pop(self::$contextes);
        }
    }

    public static function sansJournal(Closure $fn): mixed
    {
        self::$silence++;
        try {
            return $fn();
        } finally {
            self::$silence--;
        }
    }

    /** Appelé par le trait Journalise. */
    public static function auto(Model $modele, string $evenement): void
    {
        if (self::$silence > 0) {
            return;
        }
        $acteur = self::acteur();
        if ($acteur === null && self::contexteCourant() === null) {
            return; // ni compte de gestion, ni action système déclarée : rien à journaliser
        }

        [$avant, $apres] = match ($evenement) {
            'created' => [null, $modele->getAttributes()],
            'updated' => [array_intersect_key($modele->getOriginal(), $modele->getChanges()), $modele->getChanges()],
            'deleted' => [$modele->getOriginal(), null],
        };

        if ($evenement === 'updated') {
            $ignores = array_flip([...self::CHAMPS_IGNORES, ...($modele->champsNonJournalises ?? [])]);
            $avant = array_diff_key($avant, $ignores);
            $apres = array_diff_key($apres, $ignores);
            if ($apres === []) {
                return;
            }
        }

        self::enregistrer(self::nomSujet($modele).'.'.$evenement, $modele, $avant, $apres, null, $acteur);
    }

    /** Compte de gestion connecté (null pour un adhérent, un visiteur ou une tâche planifiée). */
    public static function acteur(): ?User
    {
        $user = Auth::user();

        return $user instanceof User && $user->estGestion() ? $user : null;
    }

    public static function nomSujet(Model $modele): string
    {
        return Str::snake(class_basename($modele));
    }

    public static function ipHash(): ?string
    {
        $ip = request()?->ip();

        return $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
    }

    /** @return array{action: string, motif: ?string}|null */
    private static function contexteCourant(): ?array
    {
        return self::$contextes === [] ? null : self::$contextes[array_key_last(self::$contextes)];
    }

    private static function nettoyer(array $valeurs): array
    {
        $propre = [];
        foreach ($valeurs as $cle => $valeur) {
            if (in_array($cle, self::CHAMPS_SECRETS, true)) {
                continue;
            }
            $propre[$cle] = match (true) {
                $valeur instanceof BackedEnum => $valeur->value,
                $valeur instanceof CarbonInterface => $valeur->format($valeur->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'),
                is_array($valeur) => $valeur,
                is_object($valeur) && method_exists($valeur, '__toString') => (string) $valeur,
                is_object($valeur) => null,
                default => $valeur,
            };
        }

        return $propre;
    }
}
