<?php

namespace App\Models;

use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;

class BoardMember extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'position' => 'integer'];
    }
}
