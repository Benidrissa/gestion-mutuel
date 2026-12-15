<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdherent;
use App\Models\MessageRecipient;
use App\Models\Payment;
use App\Services\CompteService;
use Tests\TestCase;

/** Lot 4 — Paiements et comptes. */
class Lot4PaiementsTest extends TestCase
{
    public function test_cas_b_par_l_ecran_paiements_puis_actif_par_la_tache_quotidienne(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->le('2025-01-15');
        $this->enGestion();

        $this->get('/gestion/paiements?q='.$a->matricule)->assertOk()->assertSee('Effet sur le compte')->assertSee("15\u{00A0}000\u{00A0}F", false);
        $this->post('/gestion/paiements', ['adherent_id' => $a->id, 'amount' => '15 000', 'purpose' => 'frais_initial', 'method' => 'especes', 'paid_on' => '2025-01-15'])
            ->assertSessionHasNoErrors()->assertSessionHas('recu');

        $a->refresh();
        $this->assertSame(StatutAdherent::EnCarence, $a->status);
        $this->assertSame('2025-03-15', $a->waiting_ends_on->toDateString());
        $this->assertSame(1, MessageRecipient::where('adherent_id', $a->id)->where('rendered_subject', 'Paiement reçu')->count());

        $this->le('2025-03-15');
        $this->artisan('mcsd:taches-quotidiennes')->assertExitCode(0);
        $this->assertSame(StatutAdherent::Actif, $a->fresh()->status);
    }

    public function test_recu_imprimable_avec_numero(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->payer($a, 15000, '2025-01-15', \App\Enums\ObjetPaiement::FraisInitial);
        $p = Payment::firstOrFail();
        $this->enGestion();

        $this->get(route('gestion.paiements.recu', $p))->assertOk()->assertSee('Reçu n° '.$p->receipt_number)->assertSee($a->matricule);
        $this->assertMatchesRegularExpression('/^R-2025-\d{5}$/', $p->receipt_number);
    }

    public function test_paiement_annule_par_le_gestionnaire_reste_visible_barre_avec_son_motif(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->payer($a, 15000, '2025-01-15', \App\Enums\ObjetPaiement::FraisInitial);
        $p = Payment::firstOrFail();

        $this->enGestion($this->admin());
        $this->post(route('gestion.paiements.annuler', $p), ['cancel_reason' => 'Erreur'])->assertForbidden();
        $this->get(route('gestion.paiements.recu', $p))->assertForbidden();

        $this->enGestion();
        $this->post(route('gestion.paiements.annuler', $p), ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->post(route('gestion.paiements.annuler', $p), ['cancel_reason' => 'Saisi deux fois'])->assertRedirect(route('gestion.paiements.recu', $p));

        $this->assertNotNull($p->fresh()->cancelled_at);
        $this->assertSame(-15000, app(CompteService::class)->situation($a)->solde);
        $this->get(route('gestion.paiements.recu', $p))->assertSee('PAIEMENT ANNULÉ')->assertSee('Saisi deux fois');
        $this->get(route('gestion.adherents.show', $a))->assertSee('class="annule"', false)->assertSee('Saisi deux fois');
        $this->get('/gestion/paiements')->assertSee($p->receipt_number)->assertSee('Annulé');
    }

    public function test_date_future_refusee_et_consultation_en_lecture_seule(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->enGestion();
        $this->post('/gestion/paiements', ['adherent_id' => $a->id, 'amount' => '5000', 'purpose' => 'avance', 'method' => 'especes', 'paid_on' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('paid_on');

        $this->enGestion($this->compteGestion(Role::Consultation));
        $this->get('/gestion/paiements?adherent='.$a->id)->assertOk()->assertDontSee('Enregistrer le paiement');
        $this->post('/gestion/paiements', ['adherent_id' => $a->id, 'amount' => '5000', 'purpose' => 'avance', 'method' => 'especes', 'paid_on' => now()->toDateString()])->assertForbidden();
        $this->assertSame(0, Payment::count());
    }

    public function test_cas_h_par_l_ecran_paiements(): void
    {
        $a = $this->adherentActif('2025-01-10', 1, false, []);
        $admin = $this->gestionnaire();
        app(\App\Services\AppelService::class)->lancer($this->decesFictif('2026-09-01'), 1500, $admin);
        $courant = app(\App\Services\AppelService::class)->lancer($this->decesFictif('2026-12-02'), 3000, $admin);
        $this->le('2026-12-05');
        $this->enGestion();

        $this->post('/gestion/paiements', ['adherent_id' => $a->id, 'amount' => '5000', 'purpose' => 'contribution', 'call_id' => $courant->id, 'method' => 'mobile_money', 'paid_on' => '2026-12-05'])->assertSessionHasNoErrors();

        $s = app(CompteService::class)->situation($a);
        $this->assertSame(0, $s->arrieres);
        $this->assertSame(4000, $s->contributionEnCours);
    }
}
