<?php

namespace App\Models;

use App\Enums\MotifRefus;
use App\Enums\StatutDemande;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande d'adhésion en ligne. data contient tout le formulaire :
 * adherent{last_name, first_names, birth_date, sex, phone, second_phone, email, neighbourhood},
 * persons[{name, relation, relation_detail, birth_date, sex}], beneficiary{name, relation, phone}.
 */
class MembershipRequest extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => StatutDemande::class,
            'data' => 'array',
            'checks' => 'array',
            'refusal_reason' => MotifRefus::class,
            'handled_at' => 'datetime',
        ];
    }

    public function getNomCompletAttribute(): string
    {
        return trim(($this->data['adherent']['last_name'] ?? '').' '.($this->data['adherent']['first_names'] ?? ''));
    }

    /** Positions demandées : le demandeur + ses personnes. */
    public function getPositionsAttribute(): int
    {
        return 1 + count($this->data['persons'] ?? []);
    }

    public function adherent(): BelongsTo
    {
        return $this->belongsTo(Adherent::class);
    }

    public function traitePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
