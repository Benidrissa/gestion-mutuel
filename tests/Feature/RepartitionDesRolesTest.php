<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdherent;
use App\Models\Payment;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Répartition des rôles (docs/01, 1.3 ; décision du porteur du projet, 15/12/2026) :
 * opérations au gestionnaire seul, fiche adhérent et code provisoire au gestionnaire et à
 * l'administrateur, réglages à l'administrateur seul. Reprise des données : gestionnaire et
 * administrateur (16/12/2026).
 */
class RepartitionDesRolesTest extends TestCase
{
    private const OPERATIONS = ['/gestion/demandes', '/gestion/paiements', '/gestion/deces', '/gestion/communications', '/gestion/adhesions/nouvelle'];

    public function test_l_administrateur_n_a_aucun_acces_aux_operations_et_arrive_sur_les_adherents(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->payer($a, 15000, '2025-01-15', \App\Enums\ObjetPaiement::FraisInitial);
        $this->enGestion($this->admin());

        $this->get('/gestion')->assertRedirect(route('gestion.adherents.index'));
        foreach (self::OPERATIONS as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(route('gestion.paiements.recu', Payment::first()))->assertForbidden();
        $this->post('/gestion/paiements', ['adherent_id' => $a->id, 'amount' => '1000', 'purpose' => 'avance', 'method' => 'especes', 'paid_on' => now()->toDateString()])->assertForbidden();
        $this->post('/gestion/communications', ['audience' => 'actifs', 'channel' => 'espace', 'subject' => 'x', 'body' => 'y', 'action' => 'envoyer'])->assertForbidden();

        $menu = $this->get('/gestion/adherents')->assertOk()->getContent();
        foreach (['Paramètres', 'Journal des saisies', 'Adhérents', 'Reprise des données'] as $present) {
            $this->assertStringContainsString($present.'</a>', $menu);
        }
        foreach (['Tableau de bord</a>', 'Paiements</a>', 'Demandes en ligne', 'Décès et appels</a>', 'Communications</a>', 'Nouvelle adhésion</a>'] as $absent) {
            $this->assertStringNotContainsString($absent, $menu);
        }
        $this->get('/gestion/demandes')->assertSee('Accès refusé');
    }

    public function test_l_administrateur_modifie_la_fiche_genere_un_code_et_debloque(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->enGestion($this->admin());

        $fiche = $this->get(route('gestion.adherents.show', $a))->assertOk();
        $fiche->assertSee('Changer le statut')->assertSee('Réinitialiser le code PIN')->assertDontSee('Enregistrer un paiement')->assertDontSee('>Déclarer un décès</a>', false);
        $this->post(route('gestion.adherents.telephone', $a), ['kind' => 'principal', 'number' => '07 55 44 33 22'])->assertSessionHasNoErrors();
        $this->post(route('gestion.adherents.personnes.store', $a), ['name' => 'Cousin', 'relation' => 'autre', 'relation_detail' => 'Cousin', 'declared_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('gestion.adherents.statut', $a), ['status' => 'suspendu', 'effective_on' => now()->toDateString(), 'reason' => 'Décision du bureau'])->assertSessionHasNoErrors();
        $this->assertSame(StatutAdherent::Suspendu, $a->fresh()->status);
        $this->post(route('gestion.adherents.acces.provisoire', $a), ['identite_verifiee' => '1'])->assertSessionHas('code_provisoire');

        $a->user->forceFill(['blocked_by_admin' => true, 'lock_count' => 3])->save();
        $this->post(route('gestion.adherents.acces.debloquer', $a))->assertSessionHasNoErrors();
        $this->assertFalse($a->user->fresh()->blocked_by_admin);
    }

    public function test_le_gestionnaire_fait_les_operations_et_la_fiche_mais_pas_les_reglages(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->enGestion();

        $this->get('/gestion')->assertOk()->assertSee('Tableau de bord');
        foreach (self::OPERATIONS as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/gestion/parametres', '/gestion/journal', '/gestion/adherents/export'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('gestion.adherents.acces.provisoire', $a), ['identite_verifiee' => '1'])->assertSessionHas('code_provisoire');
        $a->user->forceFill(['blocked_by_admin' => true])->save();
        $this->post(route('gestion.adherents.acces.debloquer', $a))->assertSessionHasNoErrors();
        $this->assertFalse($a->user->fresh()->blocked_by_admin);

        // Un compte de gestion ne se réinitialise que par l'administrateur.
        $collegue = $this->compteGestion(Role::Consultation);
        $this->post(route('gestion.parametres.comptes.pin', $collegue))->assertForbidden();
    }

    public function test_la_consultation_lit_les_operations_sans_rien_modifier(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->enGestion($this->compteGestion(Role::Consultation));

        $this->get('/gestion')->assertOk();
        foreach (['/gestion/demandes', '/gestion/paiements', '/gestion/deces', '/gestion/communications'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/gestion/adhesions/nouvelle')->assertForbidden();
        $this->post(route('gestion.adherents.acces.provisoire', $a), ['identite_verifiee' => '1'])->assertForbidden();
        $this->post(route('gestion.adherents.statut', $a), ['status' => 'suspendu', 'effective_on' => now()->toDateString(), 'reason' => 'x'])->assertForbidden();
    }

    public function test_un_administrateur_bloque_est_debloque_par_l_administrateur_seulement(): void
    {
        $admin = $this->admin();
        $bloque = $this->compteGestion(Role::Gestionnaire);
        $bloque->forceFill(['blocked_by_admin' => true, 'pin_hash' => Hash::make('258036')])->save();

        $this->enGestion();
        $this->post(route('gestion.parametres.comptes.debloquer', $bloque))->assertForbidden();
        $this->enGestion($admin);
        $this->post(route('gestion.parametres.comptes.debloquer', $bloque))->assertSessionHasNoErrors();
        $this->assertFalse($bloque->fresh()->blocked_by_admin);
    }
}
