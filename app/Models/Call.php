<?php

namespace App\Models;

use App\Enums\StatutAppel;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Appel de contribution (R4). */
class Call extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_per_position' => 'integer',
            'launched_on' => 'date',
            'due_on' => 'date',
            'positions_total' => 'integer',
            'expected_total' => 'integer',
            'status' => StatutAppel::class,
            'closed_at' => 'datetime',
        ];
    }

    public function death(): BelongsTo
    {
        return $this->belongsTo(Death::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CallLine::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
