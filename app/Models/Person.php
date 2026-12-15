<?php

namespace App\Models;

use App\Enums\Relation;
use App\Enums\StatutPersonne;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Personne déclarée = une position (adhérent principal compris). */
class Person extends Model
{
    use Journalise;

    protected $table = 'persons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'relation' => Relation::class,
            'is_nuclear_family' => 'boolean',
            'birth_date' => 'date',
            'declared_on' => 'date',
            'at_adhesion' => 'boolean',
            'initial_fee_paid_on' => 'date',
            'waiting_ends_on' => 'date',
            'status' => StatutPersonne::class,
            'status_on' => 'date',
        ];
    }

    public function getNomCompletAttribute(): string
    {
        return trim($this->last_name.' '.$this->first_names);
    }

    /** « Conjoint(e) — famille nucléaire », « Mère »… */
    public function getLienAttribute(): string
    {
        $lien = $this->relation_detail ?: $this->relation->libelle();

        return $this->is_nuclear_family ? $lien.' — famille nucléaire' : $lien;
    }

    public function adherent(): BelongsTo
    {
        return $this->belongsTo(Adherent::class);
    }

    public function feeEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'fee_entry_id');
    }

    public function death(): HasOne
    {
        return $this->hasOne(Death::class);
    }
}
