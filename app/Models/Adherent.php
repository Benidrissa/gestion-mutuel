<?php

namespace App\Models;

use App\Enums\Relation;
use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Adherent extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'joined_on' => 'date',
            'status' => StatutAdherent::class,
            'status_since' => 'date',
            'initial_fee_paid_on' => 'date',
            'waiting_ends_on' => 'date',
        ];
    }

    public function getNomCompletAttribute(): string
    {
        return trim($this->last_name.' '.$this->first_names);
    }

    public function persons(): HasMany
    {
        return $this->hasMany(Person::class)->orderByRaw("CASE relation WHEN 'principal' THEN 0 WHEN 'conjoint' THEN 1 WHEN 'enfant' THEN 2 ELSE 3 END")->orderBy('id');
    }

    public function activePersons(): HasMany
    {
        return $this->persons()->where('status', StatutPersonne::Active->value);
    }

    public function principalPerson(): HasOne
    {
        return $this->hasOne(Person::class)->where('relation', Relation::Principal->value);
    }

    public function phones(): HasMany
    {
        return $this->hasMany(Phone::class);
    }

    public function currentPhones(): HasMany
    {
        return $this->hasMany(Phone::class)->where('is_current', true);
    }

    public function telephonePrincipal(): ?Phone
    {
        return $this->currentPhones->firstWhere('kind', 'principal');
    }

    public function secondTelephone(): ?Phone
    {
        return $this->currentPhones->firstWhere('kind', 'second');
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class)->orderByDesc('valid_from')->orderByDesc('id');
    }

    public function currentBeneficiary(): HasOne
    {
        return $this->hasOne(Beneficiary::class)->whereNull('valid_to')->latestOfMany('valid_from');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(AdherentStatusHistory::class)->orderByDesc('effective_on')->orderByDesc('id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function callLines(): HasMany
    {
        return $this->hasMany(CallLine::class);
    }

    public function deaths(): HasMany
    {
        return $this->hasMany(Death::class);
    }

    public function messageRecipients(): HasMany
    {
        return $this->hasMany(MessageRecipient::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MembershipRequest::class, 'request_id');
    }
}
