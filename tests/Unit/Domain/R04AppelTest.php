<?php

namespace Tests\Unit\Domain;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Models\CallLine;
use App\Models\LedgerEntry;
use App\Services\AppelService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** R4 — Appel de contribution. */
class R04AppelTest extends TestCase
{
    public function test_cas_e_six_positions_a_1000_date_limite_20_12_2026(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $deces = $this->decesFictif('2026-12-02');

        $appel = app(AppelService::class)->lancer($deces, 1000, $this->gestionnaire());

        $this->assertSame('2026-12-20', $appel->due_on->toDateString());
        $entree = LedgerEntry::where('call_id', $appel->id)->where('adherent_id', $a->id)->firstOrFail();
        $this->assertSame(6000, $entree->debit);
        $this->assertSame('2026-12-20', $entree->due_on->toDateString());
    }

    public function test_cas_f_adherent_en_carence_ne_doit_rien(): void
    {
        $actif = $this->adherentActif('2025-01-10');
        $enCarence = $this->adhesion('2026-11-20');
        $this->payer($enCarence, 15000, '2026-11-20', \App\Enums\ObjetPaiement::FraisInitial);
        $deces = $this->decesFictif('2026-12-02');

        $appel = app(AppelService::class)->lancer($deces, null, $this->gestionnaire());

        $this->assertTrue(CallLine::where('call_id', $appel->id)->where('adherent_id', $actif->id)->exists());
        $this->assertFalse(CallLine::where('call_id', $appel->id)->where('adherent_id', $enCarence->id)->exists());
    }

    public function test_p20_en_carence_contribue_si_parametre(): void
    {
        $enCarence = $this->adhesion('2026-11-20');
        $this->payer($enCarence, 15000, '2026-11-20', \App\Enums\ObjetPaiement::FraisInitial);
        app(Parametres::class)->definir(Parametre::AppelInclutEnCarence, true, '2026-01-01');
        $deces = $this->decesFictif('2026-12-02');

        $appel = app(AppelService::class)->lancer($deces, null, $this->gestionnaire());

        $this->assertTrue(CallLine::where('call_id', $appel->id)->where('adherent_id', $enCarence->id)->exists());
    }

    public function test_p4_l_adherent_endeuille_paie_sauf_parametre(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->le('2026-12-01');
        $deces = app(\App\Services\DecesService::class)->declarer($this->personne($a, 'Personne fictive 0'), \Carbon\CarbonImmutable::parse('2026-12-01'), null, null);
        $this->le('2026-12-02');

        $appel = app(AppelService::class)->lancer($deces, null, $this->gestionnaire());
        $this->assertSame(5000, CallLine::where('call_id', $appel->id)->where('adherent_id', $a->id)->value('amount_due'), 'la mère décédée ne compte plus');
    }

    public function test_p4_exemption_de_l_adherent_endeuille(): void
    {
        $a = $this->adherentActif('2025-01-10');
        app(Parametres::class)->definir(Parametre::ExempterAdherentEndeuille, true, '2026-01-01');
        $this->le('2026-12-01');
        $deces = app(\App\Services\DecesService::class)->declarer($this->personne($a, 'Personne fictive 0'), \Carbon\CarbonImmutable::parse('2026-12-01'), null, null);

        $appel = app(AppelService::class)->lancer($deces, null, $this->gestionnaire());
        $this->assertFalse(CallLine::where('call_id', $appel->id)->where('adherent_id', $a->id)->exists());
    }

    public function test_un_seul_appel_par_deces_double_clic(): void
    {
        $this->adherentActif('2025-01-10');
        $deces = $this->decesFictif('2026-12-02');
        $service = app(AppelService::class);
        $service->lancer($deces, null, $this->gestionnaire());

        $this->expectException(ValidationException::class);
        $service->lancer($deces, null, $this->gestionnaire());
    }

    public function test_seul_le_gestionnaire_lance_l_appel_et_peut_changer_le_montant(): void
    {
        $this->adherentActif('2025-01-10');
        $deces = $this->decesFictif('2026-12-02');

        try {
            app(AppelService::class)->lancer($deces, 1500, $this->admin());
            $this->fail("L'administrateur ne lance pas d'appel.");
        } catch (ValidationException) {
        }
        $appel = app(AppelService::class)->lancer($deces, 1500, $this->gestionnaire());
        $this->assertSame(1500, $appel->amount_per_position);
    }

    public function test_suspendus_partis_decedes_ne_contribuent_pas(): void
    {
        $suspendu = $this->adherentActif('2025-01-10');
        $this->le('2026-11-01');
        app(\App\Services\StatutService::class)->changer($suspendu, \App\Enums\StatutAdherent::Suspendu, \Carbon\CarbonImmutable::parse('2026-11-01'), 'Test', null);
        $deces = $this->decesFictif('2026-12-02');

        $appel = app(AppelService::class)->lancer($deces, null, $this->gestionnaire());

        $this->assertFalse(CallLine::where('call_id', $appel->id)->where('adherent_id', $suspendu->id)->exists());
    }
}
