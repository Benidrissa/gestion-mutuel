<?php

namespace App\Models;

use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;

class SiteContent extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    public static function texte(string $key): ?self
    {
        return static::query()->where('key', $key)->first();
    }
}
