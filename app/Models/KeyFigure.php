<?php

namespace App\Models;

use App\Support\Journalise;
use Illuminate\Database\Eloquent\Model;

/** Chiffre clé du site public : valeur saisie par l'administrateur, ou NULL pour le calcul automatique. */
class KeyFigure extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['manual_value' => 'integer'];
    }
}
