<?php

namespace App\Models;

use App\Enums\DecisionAppui;
use App\Enums\ModePaiement;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Death extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'died_on' => 'date',
            'eligibility' => 'array',
            'decision' => DecisionAppui::class,
            'decided_at' => 'datetime',
            'support_amount' => 'integer',
            'paid_on' => 'date',
            'payment_method' => ModePaiement::class,
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function adherent(): BelongsTo
    {
        return $this->belongsTo(Adherent::class);
    }

    public function call(): HasOne
    {
        return $this->hasOne(Call::class);
    }
}
