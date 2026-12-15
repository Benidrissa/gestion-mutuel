<?php

namespace App\Models;

use App\Enums\StatutAdherent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdherentStatusHistory extends Model
{
    protected $table = 'adherent_status_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_status' => StatutAdherent::class,
            'new_status' => StatutAdherent::class,
            'effective_on' => 'date',
        ];
    }

    public function adherent(): BelongsTo
    {
        return $this->belongsTo(Adherent::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
