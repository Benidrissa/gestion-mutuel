<?php

namespace App\Models;

use App\Enums\ModePaiement;
use App\Enums\ObjetPaiement;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'purpose' => ObjetPaiement::class,
            'method' => ModePaiement::class,
            'paid_on' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    public function estAnnule(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function adherent(): BelongsTo
    {
        return $this->belongsTo(Adherent::class);
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(Call::class);
    }

    public function creditEntry(): HasOne
    {
        return $this->hasOne(LedgerEntry::class)->where('type', 'paiement');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function annulePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
