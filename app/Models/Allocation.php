<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Part d'un crédit affectée à une somme due (R6). */
class Allocation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'allocated_on' => 'date',
        ];
    }

    public function credit(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'credit_entry_id');
    }

    public function debit(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'debit_entry_id');
    }
}
