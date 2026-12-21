<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Compte de connexion. Le code PIN est stocké haché dans pin_hash (jamais en clair),
 * le secret TOTP est chiffré avec la clé de l'application.
 */
class User extends Authenticatable
{
    use Journalise;

    protected $guarded = ['id'];

    protected $hidden = ['pin_hash', 'totp_secret', 'remember_token'];

    /** Champs techniques de connexion : pas de ligne de journal à chaque essai. */
    public array $champsNonJournalises = ['last_login_at', 'failed_attempts', 'locked_until', 'lock_count', 'totp_last_step', 'remember_token'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'pin_temporary' => 'boolean',
            'pin_expires_at' => 'datetime',
            'pin_changed_at' => 'datetime',
            'totp_secret' => 'encrypted',
            'totp_enabled_at' => 'datetime',
            'locked_until' => 'datetime',
            'blocked_by_admin' => 'boolean',
            'activated_at' => 'datetime',
            'provisional_requested_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Appareils mémorisés : tous oubliés dès que le code PIN ou la double vérification change,
        // ou que le compte est fermé, quel que soit l'écran ou la commande qui fait le changement.
        static::updated(function (User $user) {
            if ($user->wasChanged(['pin_hash', 'totp_secret']) || ($user->wasChanged('is_active') && ! $user->is_active)) {
                $user->knownDevices()->delete();
            }
        });
    }

    public function getAuthPassword(): string
    {
        return (string) $this->pin_hash;
    }

    public function getAuthPasswordName(): string
    {
        return 'pin_hash';
    }

    public function adherent(): BelongsTo
    {
        return $this->belongsTo(Adherent::class);
    }

    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(RecoveryCode::class);
    }

    public function knownDevices(): HasMany
    {
        return $this->hasMany(KnownDevice::class);
    }

    public function estGestion(): bool
    {
        return $this->role->estGestion();
    }

    public function estAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function estGestionnaire(): bool
    {
        return $this->role === Role::Gestionnaire;
    }

    /** Admin ou gestionnaire : fiche adhérent, code provisoire, déblocage. Le rôle consultation ne fait que lire. */
    public function peutSaisir(): bool
    {
        return $this->role === Role::Admin || $this->role === Role::Gestionnaire;
    }

    public function estAdherent(): bool
    {
        return $this->role === Role::Adherent;
    }

    public function totpActive(): bool
    {
        return $this->totp_enabled_at !== null && $this->totp_secret !== null;
    }

    public function aUnCodePin(): bool
    {
        return $this->pin_hash !== null;
    }

    public function estBloque(): bool
    {
        return $this->blocked_by_admin || ($this->locked_until !== null && $this->locked_until->isFuture());
    }
}
