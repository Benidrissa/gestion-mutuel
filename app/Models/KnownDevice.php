<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Appareil mémorisé après une connexion complète : il rouvre la session sans redemander le code
 * PIN ni la double vérification. Le jeton du cookie est stocké haché (SHA-256), jamais en clair.
 */
class KnownDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
