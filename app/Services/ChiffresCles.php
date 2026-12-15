<?php

namespace App\Services;

use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Models\Adherent;
use App\Models\Death;
use App\Models\Person;

/**
 * Chiffres clés publics, calculés à partir de la base (docs/04, 4.3) : adhérents principaux non
 * partis ni décédés, personnes déclarées actives, décès avec appui versé, total des appuis versés.
 */
class ChiffresCles
{
    /** @return array{personnes: int, adherents: int, cas_assistes: int, montant_decaisse: int} */
    public function calculer(): array
    {
        $membres = Adherent::whereNotIn('status', [StatutAdherent::Parti->value, StatutAdherent::Decede->value]);

        return [
            'personnes' => Person::where('status', StatutPersonne::Active->value)->whereIn('adherent_id', (clone $membres)->select('id'))->count(),
            'adherents' => (clone $membres)->count(),
            'cas_assistes' => Death::whereNotNull('paid_on')->count(),
            'montant_decaisse' => (int) Death::whereNotNull('paid_on')->sum('support_amount'),
        ];
    }
}
