<?php

namespace Tests\Feature;

use App\Enums\DecisionAppui;
use App\Enums\StatutAppel;
use App\Models\Call;
use App\Models\Death;
use App\Models\MessageRecipient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Lot 5 — Décès et appels de contribution. */
class Lot5DecesAppelsTest extends TestCase
{
    public function test_declaration_avec_verification_automatique_et_justificatif_prive(): void
    {
        Storage::fake('local');
        $a = $this->adherentActif('2025-01-10');
        $mere = $this->personne($a, 'Personne fictive 0');
        $this->le('2026-12-12');
        $this->enGestion();

        $this->get('/gestion/deces?personne='.$mere->id.'&date=2026-12-11')->assertOk()
            ->assertSee('Carence terminée')->assertSee('Aucun arriéré au moment du décès')->assertSee("500\u{00A0}000\u{00A0}F", false);

        $this->post('/gestion/deces', ['person_id' => $mere->id, 'died_on' => '2026-12-11', 'document' => UploadedFile::fake()->create('acte.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $deces = Death::firstOrFail();
        $this->assertSame(DecisionAppui::Eligible, $deces->decision);
        Storage::disk('local')->assertExists($deces->document_path);
        $this->assertStringStartsWith('justificatifs/', $deces->document_path);
        $this->get(route('gestion.deces.justificatif', $deces))->assertOk();
        $this->post('/deconnexion');
        $this->get(route('gestion.deces.justificatif', $deces))->assertRedirect(route('connexion'));
    }

    public function test_lancement_par_l_ecran_messages_personnels_et_double_clic(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $b = $this->adherentActif('2025-02-10', 0, false, []);
        $deces = $this->decesFictif('2026-12-02');
        $this->enGestion();

        $this->get('/gestion/deces?deces='.$deces->id)->assertOk()->assertSee('Lancer l\'appel de contribution', false)->assertSee('20/12/2026');
        $this->post('/gestion/appels', ['death_id' => $deces->id, 'email' => '1'])->assertSessionHasNoErrors();
        $this->post('/gestion/appels', ['death_id' => $deces->id, 'email' => '1'])->assertSessionHasErrors('death_id');

        $this->assertSame(1, Call::count());
        $appel = Call::first();
        $this->assertSame(7 * 1000, $appel->expected_total);
        $message = MessageRecipient::where('adherent_id', $a->id)->latest('id')->first();
        $this->assertStringContainsString("6\u{00A0}000\u{00A0}F", $message->rendered_body);
        $this->assertStringContainsString('20/12/2026', $message->rendered_body);
        $this->assertSame(1, MessageRecipient::where('adherent_id', $b->id)->count() - MessageRecipient::where('adherent_id', $b->id)->where('rendered_subject', 'not like', 'Appel%')->count());
    }

    public function test_le_gestionnaire_lance_l_appel_et_change_le_montant_l_administrateur_non(): void
    {
        $this->adherentActif('2025-01-10');
        $deces = $this->decesFictif('2026-12-02');

        $this->enGestion($this->admin());
        $this->post('/gestion/appels', ['death_id' => $deces->id, 'amount_per_position' => '1 500'])->assertForbidden();

        $this->enGestion();
        $this->post('/gestion/appels', ['death_id' => $deces->id, 'amount_per_position' => '1 500'])->assertSessionHasNoErrors();
        $this->assertSame(1500, Call::first()->amount_per_position);
    }

    public function test_decision_hors_regle_reservee_au_gestionnaire_puis_versement_et_chiffres_publics(): void
    {
        $a = $this->adherentActif('2025-01-10', 3, false, []);
        app(\App\Services\AppelService::class)->lancer($this->decesFictif('2026-09-01'), 750, $this->gestionnaire());
        $this->le('2026-12-12');
        $deces = app(\App\Services\DecesService::class)->declarer($this->personne($a, 'Enfant fictif 1'), \Carbon\CarbonImmutable::parse('2026-12-12'), null, null);
        $this->assertSame(DecisionAppui::EnAttente, $deces->decision);

        $this->enGestion($this->admin());
        $this->post(route('gestion.deces.decision', $deces), ['accorder' => '1', 'reason' => 'x'])->assertForbidden();

        $this->enGestion();
        $this->post(route('gestion.deces.decision', $deces), ['accorder' => '1', 'reason' => 'Arriérés réglés le lendemain'])->assertSessionHasNoErrors();
        $this->post(route('gestion.deces.versement', $deces), ['paid_on' => '2026-12-13', 'payment_method' => 'mobile_money'])
            ->assertSessionHasErrors(['paid_on' => "Date ne peut pas être après aujourd'hui."]);
        $this->post(route('gestion.deces.versement', $deces), ['paid_on' => '2026-12-12', 'payment_method' => 'mobile_money'])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-12', $deces->fresh()->paid_on->toDateString());
        $this->get('/')->assertSee("500\u{00A0}000\u{00A0}F", false);
        $this->assertSame(1, app(\App\Services\ChiffresCles::class)->calculer()['cas_assistes']);
    }

    public function test_historique_taux_de_collecte_et_cloture(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $appel = app(\App\Services\AppelService::class)->lancer($this->decesFictif('2026-12-02'), 1000, $this->gestionnaire());
        $this->payer($a, 6000, '2026-12-05');
        $this->enGestion();

        $this->get('/gestion/deces')->assertSee($appel->reference)->assertSee('100 %');
        $this->post(route('gestion.appels.cloturer', $appel))->assertSessionHasNoErrors();
        $this->assertSame(StatutAppel::Clos, $appel->fresh()->status);
    }
}
