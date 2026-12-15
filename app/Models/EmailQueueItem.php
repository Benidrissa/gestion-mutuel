<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailQueueItem extends Model
{
    protected $table = 'email_queue';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'available_at' => 'datetime',
            'sent_at' => 'datetime',
            'attempts' => 'integer',
            'priority' => 'integer',
        ];
    }
}
