<?php

namespace Tests\Unit\Domain;

use App\Domain\Adhesion\Carence;
use App\Enums\ObjetPaiement;
use App\Enums\StatutAdherent;
use App\Services\TachesQuotidiennes;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** R3 — Carence et passage à « actif ». */
class R03CarenceTest extends TestCase
{
    public function test_cas_b_carence_puis_actif_le_15_03_2025(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->assertSame(StatutAdherent::FraisInitialDu, $a->status);

        $this->payer($a, 15000, '2025-01-15', ObjetPaiement::FraisInitial);
        $a->refresh();
        $this->assertSame(StatutAdherent::EnCarence, $a->status);
        $this->assertSame('2025-03-15', $a->waiting_ends_on->toDateString());

        $this->le('2025-03-14');
        app(TachesQuotidiennes::class)->executer();
        $this->assertSame(StatutAdherent::EnCarence, $a->fresh()->status);

        $this->le('2025-03-15');
        app(TachesQuotidiennes::class)->executer();
        $this->assertSame(StatutAdherent::Actif, $a->fresh()->status);
    }

    public function test_cas_c_fin_de_mois(): void
    {
        $this->assertSame('2027-02-28', Carence::fin(CarbonImmutable::parse('2026-12-31'), 2)->toDateString());
        $this->assertSame('2028-02-29', Carence::fin(CarbonImmutable::parse('2027-12-31'), 2)->toDateString(), 'année bissextile');
    }

    public function test_cas_d_paiement_en_deux_fois(): void
    {
        $a = $this->adhesion('2027-01-05');
        $this->payer($a, 10000, '2027-01-05', ObjetPaiement::FraisInitial);
        $this->assertSame(StatutAdherent::FraisInitialDu, $a->fresh()->status);

        $this->payer($a, 5000, '2027-02-10', ObjetPaiement::FraisInitial);
        $a->refresh();
        $this->assertSame(StatutAdherent::EnCarence, $a->status);
        $this->assertSame('2027-02-10', $a->initial_fee_paid_on->toDateString());
        $this->assertSame('2027-04-10', $a->waiting_ends_on->toDateString());
    }

    public function test_la_duree_appliquee_est_celle_du_jour_du_paiement_complet(): void
    {
        app(\App\Domain\Parametres\Parametres::class)->definir(\App\Domain\Parametres\Parametre::DureeCarenceMois, 3, '2027-02-01');
        $a = $this->adhesion('2027-01-05');
        $this->payer($a, 15000, '2027-02-10', ObjetPaiement::FraisInitial);

        $this->assertSame('2027-05-10', $a->fresh()->waiting_ends_on->toDateString());
    }
}
