<?php

namespace App\Models;

use App\Enums\TypeMouvement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ligne du registre des mouvements : un débit (somme due) ou un crédit (paiement). */
class LedgerEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'due_on' => 'date',
            'type' => TypeMouvement::class,
            'debit' => 'integer',
            'credit' => 'integer',
        ];
    }

    public function adherent(): BelongsTo
    {
        return $this->belongsTo(Adherent::class);
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(Call::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** Affectations reçues par ce débit. */
    public function allocationsRecues(): HasMany
    {
        return $this->hasMany(Allocation::class, 'debit_entry_id');
    }

    /** Affectations faites par ce crédit. */
    public function allocationsFaites(): HasMany
    {
        return $this->hasMany(Allocation::class, 'credit_entry_id');
    }
}
