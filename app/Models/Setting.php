<?php

namespace App\Models;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Support\Journalise;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Une valeur de paramètre avec sa date d'effet (R12). */
class Setting extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
        ];
    }

    /** Setting::valueAt('frais_par_personne', '2027-05-31') */
    public static function valueAt(string $key, CarbonInterface|string|null $date = null): int|bool
    {
        return app(Parametres::class)->valeur(Parametre::from($key), $date);
    }

    public function parametre(): Parametre
    {
        return Parametre::from($this->key);
    }
}
