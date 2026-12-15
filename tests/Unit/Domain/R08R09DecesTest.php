<?php

namespace Tests\Unit\Domain;

use App\Enums\DecisionAppui;
use App\Enums\StatutAdherent;
use App\Services\AdhesionService;
use App\Services\AppelService;
use App\Services\DecesService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** R8 — Éligibilité ; R9 — Bénéficiaire et montant de l'appui. */
class R08R09DecesTest extends TestCase
{
    public function test_adherent_actif_a_jour_deces_d_un_enfant_eligible(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->le('2026-12-12');
        $deces = app(DecesService::class)->declarer($this->personne($a, 'Enfant fictif 1'), CarbonImmutable::parse('2026-12-12'), null, null);

        $this->assertSame(DecisionAppui::Eligible, $deces->decision);
        $this->assertSame('adherent', $deces->beneficiary_type);
        $this->assertSame($a->nom_complet, $deces->beneficiary_name);
        $this->assertSame(500000, $deces->support_amount);
    }

    public function test_cas_l_carence_de_la_personne_ajoutee_non_terminee(): void
    {
        $a = $this->adherentActif('2025-01-10', 3, true, []);
        $this->le('2027-01-10');
        $mere = app(AdhesionService::class)->ajouterPersonne($a, ['name' => 'Mère fictive', 'relation' => 'autre', 'relation_detail' => 'Mère', 'declared_on' => '2027-01-10'], null);
        $this->payer($a, 5000, '2027-01-10', \App\Enums\ObjetPaiement::FraisInitial);
        $this->assertSame('2027-03-10', $mere->fresh()->waiting_ends_on->toDateString());

        $this->le('2027-02-01');
        $deces = app(DecesService::class)->declarer($mere->fresh(), CarbonImmutable::parse('2027-02-01'), null, null);

        $this->assertSame(DecisionAppui::EnAttente, $deces->decision);
        $carence = collect($deces->eligibility)->firstWhere('cle', 'carence');
        $this->assertFalse($carence['ok']);
        $this->assertStringContainsString('10/03/2027', $carence['libelle']);
    }

    public function test_cas_m_arrieres_au_moment_du_deces(): void
    {
        $a = $this->adherentActif('2025-01-10', 3, false, []); // 4 positions
        app(AppelService::class)->lancer($this->decesFictif('2026-09-01'), 750, $this->gestionnaire()); // 3 000 F, échéance passée
        $this->le('2026-12-12');

        $deces = app(DecesService::class)->declarer($this->personne($a, 'Enfant fictif 2'), CarbonImmutable::parse('2026-12-12'), null, null);

        $this->assertSame(DecisionAppui::EnAttente, $deces->decision);
        $this->assertFalse(collect($deces->eligibility)->firstWhere('cle', 'arrieres')['ok']);
    }

    public function test_p5_seul_le_gestionnaire_accorde_avec_motif(): void
    {
        $a = $this->adherentActif('2025-01-10', 3, false, []);
        app(AppelService::class)->lancer($this->decesFictif('2026-09-01'), 750, $this->gestionnaire());
        $this->le('2026-12-12');
        $deces = app(DecesService::class)->declarer($this->personne($a, 'Enfant fictif 2'), CarbonImmutable::parse('2026-12-12'), null, null);

        try {
            app(DecesService::class)->decider($deces, true, 'Situation particulière', $this->admin());
            $this->fail("L'administrateur ne doit pas pouvoir décider.");
        } catch (ValidationException) {
        }
        app(DecesService::class)->decider($deces, true, 'Arriérés réglés le lendemain', $admin = $this->gestionnaire());

        $this->assertSame(DecisionAppui::AccordeParAdmin, $deces->fresh()->decision);
        $this->assertDatabaseHas('audit_log', ['action' => 'deces.decision', 'reason' => 'Arriérés réglés le lendemain', 'user_id' => $admin->id]);
    }

    public function test_cas_n_deces_de_l_adherent_principal(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->le('2026-12-12');

        $deces = app(DecesService::class)->declarer($a->principalPerson, CarbonImmutable::parse('2026-12-12'), null, null);

        $this->assertSame(DecisionAppui::Eligible, $deces->decision);
        $this->assertSame('ayant_droit', $deces->beneficiary_type);
        $this->assertStringContainsString('Personne fictive B', $deces->beneficiary_name);
        $this->assertSame(500000, $deces->support_amount);
        $this->assertSame(StatutAdherent::Decede, $a->fresh()->status);
    }

    public function test_r9_ayant_droit_a_la_date_du_deces(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->le('2026-12-20');
        app(AdhesionService::class)->changerAyantDroit($a, ['name' => 'Nouvel ayant droit', 'relation' => 'fille'], CarbonImmutable::parse('2026-12-20'), null);

        $avant = app(DecesService::class)->evaluer($a->principalPerson, CarbonImmutable::parse('2026-12-15'));
        $apres = app(DecesService::class)->evaluer($a->principalPerson, CarbonImmutable::parse('2026-12-21'));

        $this->assertStringContainsString('Personne fictive B', $avant['beneficiaire']['nom']);
        $this->assertStringContainsString('Nouvel ayant droit', $apres['beneficiaire']['nom']);
    }

    public function test_r9_montant_de_l_appui_en_vigueur_a_la_date_du_deces(): void
    {
        app(\App\Domain\Parametres\Parametres::class)->definir(\App\Domain\Parametres\Parametre::MontantAppui, 600000, '2027-01-01');
        $a = $this->adherentActif('2025-01-10');
        $this->le('2027-01-05');

        $this->assertSame(500000, app(DecesService::class)->evaluer($this->personne($a, 'Enfant fictif 1'), CarbonImmutable::parse('2026-12-31'))['montant']);
        $this->assertSame(600000, app(DecesService::class)->evaluer($this->personne($a, 'Enfant fictif 1'), CarbonImmutable::parse('2027-01-02'))['montant']);
    }
}
