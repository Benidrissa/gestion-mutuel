<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\SiteContent;
use App\Models\User;
use App\Services\AppelService;
use Tests\TestCase;

/** Lot 8 — Tableaux de bord et paramètres. */
class Lot8TableauxParametresTest extends TestCase
{
    public function test_le_gestionnaire_ne_peut_pas_modifier_les_parametres(): void
    {
        $this->enGestion();
        $this->get('/gestion')->assertOk()->assertDontSee('Paramètres</a>', false);
        $this->get('/gestion/parametres')->assertForbidden();
        $this->post('/gestion/parametres', ['key' => 'frais_par_personne', 'value' => '6000', 'effective_from' => now()->toDateString()])->assertForbidden();
        $this->assertSame(5000, Setting::valueAt('frais_par_personne'));
    }

    public function test_date_d_effet_future_ne_change_rien_avant_cette_date_cas_k(): void
    {
        $this->le('2027-05-20');
        $this->enGestion($this->admin());
        $this->get('/gestion/parametres')->assertOk()->assertSee('Frais initial par personne');

        $this->post('/gestion/parametres', ['key' => 'frais_par_personne', 'value' => '6 000', 'effective_from' => '2027-06-01'])->assertSessionHasNoErrors();
        $this->post('/gestion/parametres', ['key' => 'frais_par_personne', 'value' => '7000', 'effective_from' => '2027-05-01'])->assertSessionHasErrors('effective_from');

        $this->assertSame(5000, Setting::valueAt('frais_par_personne', '2027-05-31'));
        $this->assertSame(6000, Setting::valueAt('frais_par_personne', '2027-06-01'));
        $this->get('/gestion/parametres')->assertSee('à partir du 01/06/2027');
        $this->assertDatabaseHas('audit_log', ['action' => 'parametre.modifie']);
    }

    public function test_cas_j_montant_par_position_a_partir_d_une_date(): void
    {
        $this->le('2027-02-01');
        $this->enGestion($this->admin());
        $this->post('/gestion/parametres', ['key' => 'montant_par_position', 'value' => '1500', 'effective_from' => '2027-03-01'])->assertSessionHasNoErrors();

        $this->assertSame(1000, app(AppelService::class)->apercu(null, null, \Carbon\CarbonImmutable::parse('2027-02-15'))['montant']);
        $this->assertSame(1500, app(AppelService::class)->apercu(null, null, \Carbon\CarbonImmutable::parse('2027-03-05'))['montant']);
    }

    public function test_a_traiter_contient_les_numeros_non_confirmes_depuis_12_mois(): void
    {
        $this->adherentActif('2025-01-10');
        $this->le('2026-02-01');
        $this->enGestion();

        $this->get('/gestion')->assertSee('numéro de téléphone non confirmé depuis 12 mois');
        $this->get('/gestion/adherents?filtre=a_confirmer')->assertSee('Adhérent fictif');
    }

    public function test_tableau_de_bord_indicateurs_appel_en_cours_et_dernieres_operations(): void
    {
        $this->adherentActif('2025-01-10');
        $admin = $this->gestionnaire();
        $this->actingAs($admin);
        $appel = app(AppelService::class)->lancer($this->decesFictif('2026-12-02'), 1000, $admin);
        $this->le('2026-12-14');
        $this->enGestion($admin);

        $this->get('/gestion')->assertOk()
            ->assertSee('Appel en cours : '.$appel->reference)
            ->assertSee('Appel '.$appel->reference.' lancé')
            ->assertSee($admin->name)
            ->assertSee("pas encore payé l'appel ".$appel->reference);
    }

    public function test_creation_d_un_compte_de_gestion_avec_code_provisoire_puis_double_verification(): void
    {
        $this->enGestion($this->admin());
        $this->post('/gestion/parametres/comptes', ['name' => 'Trésorier fictif', 'login' => 'tresorier', 'email' => 'tresorier@exemple.com', 'role' => 'consultation'])
            ->assertSessionHas('code_compte');
        $code = session('code_compte')['code'];
        $this->post('/deconnexion');

        $this->post('/connexion', ['login' => 'tresorier', 'pin' => $code])->assertRedirect(route('pin.changer'));
        $this->post('/code-pin/changer', ['pin' => '840271', 'pin_confirmation' => '840271'])->assertRedirect(route('totp'));
        $this->get('/gestion')->assertRedirect(route('totp'));
    }

    public function test_reinitialiser_la_double_verification_d_un_autre_compte_mais_pas_la_sienne(): void
    {
        $admin = $this->enGestion($this->admin());
        $gestionnaire = $this->compteGestion();

        $this->post(route('gestion.parametres.comptes.totp', $gestionnaire))->assertSessionHasNoErrors();
        $this->assertFalse($gestionnaire->fresh()->totpActive());
        $this->post(route('gestion.parametres.comptes.totp', $admin))->assertSessionHasErrors('totp');
        $this->assertTrue($admin->fresh()->totpActive());
    }

    public function test_textes_du_site_public_modifiables(): void
    {
        $this->enGestion($this->admin());
        $texte = SiteContent::where('key', 'contact_telephone')->first();

        $this->post(route('gestion.parametres.textes', $texte), ['body' => '+225 27 00 00 00 00'])->assertSessionHasNoErrors();
        $this->post('/deconnexion');
        $this->get('/')->assertSee('+225 27 00 00 00 00');
    }

    public function test_journal_reserve_a_l_administrateur(): void
    {
        $this->enGestion();
        $this->get('/gestion/journal')->assertForbidden();
        $this->enGestion($this->admin());
        $this->get('/gestion/journal')->assertOk()->assertSee('Journal des saisies');
    }
}
