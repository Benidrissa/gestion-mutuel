<?php

namespace Tests\Feature;

use App\Enums\ObjetPaiement;
use App\Models\MessageRecipient;
use App\Models\Payment;
use App\Services\AppelService;
use App\Services\CompteService;
use Tests\TestCase;

/** Lot 7 — Espace adhérent (consultation seule). */
class Lot7EspaceAdherentTest extends TestCase
{
    private function casG()
    {
        $a = $this->adherentActif('2025-01-10');
        $this->payer($a, 2000, '2026-11-01', ObjetPaiement::Avance);
        app(AppelService::class)->lancer($this->decesFictif('2026-12-02'), 1000, $this->gestionnaire());
        $this->le('2026-12-14');

        return $a->fresh();
    }

    public function test_bandeau_de_contribution_attendue_avec_le_detail_du_calcul(): void
    {
        $a = $this->casG();
        $this->actingAs($a->user);

        $this->get('/espace')->assertOk()
            ->assertSee("Il vous reste 4\u{00A0}000\u{00A0}F à payer avant le 20/12/2026, soit dans 6 jours", false)
            ->assertSee("6 positions × 1\u{00A0}000\u{00A0}F = 6\u{00A0}000\u{00A0}F, moins votre avance de 2\u{00A0}000\u{00A0}F", false);
    }

    public function test_montants_identiques_a_ceux_de_la_fiche_de_gestion(): void
    {
        $a = $this->casG();
        $s = app(CompteService::class)->situation($a);

        $this->actingAs($a->user);
        $espace = $this->get('/espace/cotisations')->assertOk()->getContent();
        $this->enGestion();
        $fiche = $this->get(route('gestion.adherents.show', $a))->getContent();

        foreach ([$s->solde, $s->arrieres, $s->avance] as $montant) {
            $this->assertStringContainsString(fcfa($montant), $espace);
            $this->assertStringContainsString(fcfa($montant), $fiche);
        }
        $this->assertSame(-4000, $s->solde);
    }

    public function test_numeros_en_partie_masques(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->actingAs($a->user);
        $numero = $a->telephonePrincipal()->number;

        $this->get('/espace/compte')->assertSee(tel_masque($numero))->assertDontSee(tel($numero));
        $this->get('/espace/personnes')->assertSee('+225 07 •• •• 99 99')->assertSee('Personne fictive B');
    }

    public function test_un_adherent_ne_voit_pas_le_recu_d_un_autre_en_changeant_l_adresse(): void
    {
        $a = $this->adhesion('2025-01-10');
        $b = $this->adhesion('2025-01-11');
        $this->payer($a, 15000, '2025-01-15', ObjetPaiement::FraisInitial);
        $this->payer($b, 15000, '2025-01-15', ObjetPaiement::FraisInitial);
        $recuA = Payment::where('adherent_id', $a->id)->first();
        $recuB = Payment::where('adherent_id', $b->id)->first();

        $this->actingAs($a->user);
        $this->get(route('espace.recu', $recuA))->assertOk()->assertSee($recuA->receipt_number);
        $this->get(route('espace.recu', $recuB))->assertForbidden();
        $this->get('/espace/cotisations')->assertDontSee($b->nom_complet);
    }

    public function test_notifications_et_tout_marquer_comme_lu(): void
    {
        $a = $this->casG();
        $this->actingAs($a->user);
        $this->assertGreaterThan(0, MessageRecipient::where('adherent_id', $a->id)->whereNull('read_at')->count());

        $this->get('/espace/notifications')->assertOk()->assertSee('Appel de contribution');
        $this->post('/espace/notifications/tout-lu')->assertSessionHas('ok');
        $this->assertSame(0, MessageRecipient::where('adherent_id', $a->id)->whereNull('read_at')->count());
    }

    public function test_l_adherent_ne_peut_rien_modifier_d_autre_que_son_code_pin(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->actingAs($a->user);

        $this->post('/gestion/paiements', ['adherent_id' => $a->id, 'amount' => '1000', 'purpose' => 'avance', 'method' => 'especes', 'paid_on' => now()->toDateString()])->assertForbidden();
        $this->post(route('gestion.adherents.ayant-droit', $a), ['name' => 'X', 'relation' => 'Y', 'valid_from' => now()->toDateString()])->assertForbidden();
        $this->assertSame(0, Payment::count());
    }
}
