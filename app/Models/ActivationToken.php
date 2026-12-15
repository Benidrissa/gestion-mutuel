<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jeton à usage unique, stocké haché (SHA-256) : le lien envoyé contient le jeton en clair. */
class ActivationToken extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function estValable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
