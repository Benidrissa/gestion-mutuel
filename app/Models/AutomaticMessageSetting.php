<?php

namespace App\Models;

use App\Enums\TypeMessageAuto;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;

class AutomaticMessageSetting extends Model
{
    use Journalise;

    protected $primaryKey = 'type';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => TypeMessageAuto::class,
            'is_enabled' => 'boolean',
            'days_before' => 'integer',
        ];
    }
}
