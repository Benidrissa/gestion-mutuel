<?php

namespace Tests\Unit\Domain;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Models\CallLine;
use App\Services\AppelService;
use App\Services\DecesService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** R1 — Positions. */
class R01PositionsTest extends TestCase
{
    public function test_cas_a_six_positions_adherent_compris(): void
    {
        $a = $this->adhesion('2025-01-10');

        $this->assertCount(6, $a->activePersons);
    }

    public function test_cas_o_un_enfant_decede_ne_compte_plus_pour_l_appel_suivant(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->le('2026-12-05');
        app(DecesService::class)->declarer($this->personne($a, 'Enfant fictif 2'), CarbonImmutable::parse('2026-12-05'), null, null);

        $deces = $this->decesFictif('2027-01-10');
        $appel = app(AppelService::class)->lancer($deces, null, $this->gestionnaire());

        $ligne = CallLine::where('call_id', $appel->id)->where('adherent_id', $a->id)->firstOrFail();
        $this->assertSame(5, $ligne->positions);
        $this->assertSame(5000, $ligne->amount_due);
    }

    public function test_p3_famille_comptee_pour_une_position_si_parametre(): void
    {
        $a = $this->adherentActif('2025-01-10');
        app(Parametres::class)->definir(Parametre::UnePositionParMembreFamille, false, '2025-01-01');
        $deces = $this->decesFictif('2026-12-02');

        $appel = app(AppelService::class)->lancer($deces, null, $this->gestionnaire());

        // adhérent + famille (1) + mère = 3 positions
        $this->assertSame(3, CallLine::where('call_id', $appel->id)->where('adherent_id', $a->id)->value('positions'));
    }
}
