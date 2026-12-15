<?php

namespace Tests\Unit\Domain;

use App\Domain\Compte\Affectation;
use App\Domain\Compte\Mouvement;
use App\Enums\ObjetPaiement;
use App\Models\Payment;
use App\Services\AppelService;
use App\Services\CompteService;
use App\Services\PaiementService;
use Tests\TestCase;

/** R5 — Solde ; R6 — Affectation des paiements ; R7 — Arriérés et contribution en cours. */
class R05R06R07CompteTest extends TestCase
{
    private function situation($a)
    {
        return app(CompteService::class)->situation($a->fresh());
    }

    public function test_cas_g_avance_deduite_du_prochain_appel(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->payer($a, 2000, '2026-11-01', ObjetPaiement::Avance);
        $this->assertSame(2000, $this->situation($a)->avance);

        $deces = $this->decesFictif('2026-12-02');
        app(AppelService::class)->lancer($deces, 1000, $this->gestionnaire());

        $s = $this->situation($a);
        $this->assertSame(0, $s->avance, 'avance déduite');
        $this->assertSame(4000, $s->contributionEnCours, 'reste à payer');
        $this->assertSame(-4000, $s->solde);
    }

    public function test_cas_h_paiement_sur_l_ancien_appel_d_abord(): void
    {
        $a = $this->adherentActif('2025-01-10', 1, false, []); // 2 positions
        $admin = $this->gestionnaire();
        $ancien = app(AppelService::class)->lancer($this->decesFictif('2026-09-01'), 1500, $admin);   // 3 000 F, échéance 19/09
        $courant = app(AppelService::class)->lancer($this->decesFictif('2026-12-02'), 3000, $admin);  // 6 000 F, échéance 20/12
        $this->le('2026-12-05');
        $this->assertSame(3000, $this->situation($a)->arrieres);

        $this->payer($a, 5000, '2026-12-05');

        $s = $this->situation($a);
        $this->assertSame(0, $s->arrieres);
        $this->assertSame(4000, $s->contributionEnCours);
        $this->assertSame(0, app(CompteService::class)->resteSurAppel($a, $ancien));
        $this->assertSame(4000, app(CompteService::class)->resteSurAppel($a, $courant));
    }

    public function test_cas_h_calcul_pur(): void
    {
        $affectations = Affectation::calculer([
            new Mouvement(1, '2026-09-01', 3000, 0, '2026-09-19'),
            new Mouvement(2, '2026-12-02', 6000, 0, '2026-12-20'),
            new Mouvement(3, '2026-12-05', 0, 5000),
        ]);

        $this->assertSame([
            ['credit' => 3, 'debit' => 1, 'montant' => 3000, 'date' => '2026-12-05'],
            ['credit' => 3, 'debit' => 2, 'montant' => 2000, 'date' => '2026-12-05'],
        ], $affectations);
    }

    public function test_cas_i_avance_puis_appel(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->payer($a, 10000, '2026-11-01', ObjetPaiement::Avance);
        $this->assertSame(10000, $this->situation($a)->avance);

        app(AppelService::class)->lancer($this->decesFictif('2026-12-02'), 1000, $this->gestionnaire());

        $s = $this->situation($a);
        $this->assertSame(4000, $s->avance);
        $this->assertSame(4000, $s->solde);
        $this->assertSame(0, $s->contributionEnCours);
    }

    public function test_r5_le_solde_est_la_somme_des_mouvements(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->assertSame(-15000, $this->situation($a)->solde);
        $this->payer($a, 20000, '2025-01-15', ObjetPaiement::FraisInitial);
        $this->assertSame(5000, $this->situation($a)->solde);
        $this->assertSame(5000, $this->situation($a)->avance);
    }

    public function test_r7_frais_initial_du_hors_arrieres(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->le('2025-06-01');
        $s = $this->situation($a);
        $this->assertSame(15000, $s->fraisInitialDu);
        $this->assertSame(0, $s->arrieres);
    }

    public function test_annulation_d_un_paiement(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->payer($a, 15000, '2025-01-15', ObjetPaiement::FraisInitial);
        $this->assertSame(0, $this->situation($a)->solde);

        $paiement = Payment::where('adherent_id', $a->id)->firstOrFail();
        app(PaiementService::class)->annuler($paiement, 'Saisi deux fois par erreur', $this->admin());

        $this->assertNotNull($paiement->fresh()->cancelled_at, 'le paiement reste, marqué annulé');
        $this->assertSame(-15000, $this->situation($a)->solde);
        $this->assertSame(15000, $this->situation($a)->fraisInitialDu);
        $this->assertSame(\App\Enums\StatutAdherent::FraisInitialDu, $a->fresh()->status);
        $this->assertDatabaseHas('audit_log', ['action' => 'paiement.annule', 'reason' => 'Saisi deux fois par erreur']);
    }
}
