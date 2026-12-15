<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdherent;
use App\Enums\StatutDemande;
use App\Models\Adherent;
use App\Models\AuditLog;
use App\Services\AdhesionService;
use App\Services\CompteService;
use App\Services\DemandeService;
use Tests\TestCase;

/** Lot 3 — Adhésions et fiche adhérent. */
class Lot3AdhesionsTest extends TestCase
{
    private function fiche(array $surcharge = []): array
    {
        return array_replace_recursive([
            'adherent' => ['last_name' => 'Adhérent', 'first_names' => 'fictif 01', 'birth_date' => '1980-03-14', 'sex' => 'M',
                'phone' => '07 00 00 00 01', 'second_phone' => '', 'email' => '', 'neighbourhood' => '[Quartier]', 'joined_on' => '2025-01-10'],
            'famille_cochee' => '1',
            'famille' => [['name' => 'Conjointe fictive', 'relation' => 'conjoint'], ['name' => 'Enfant fictif 1', 'relation' => 'enfant'],
                ['name' => 'Enfant fictif 2', 'relation' => 'enfant'], ['name' => 'Enfant fictif 3', 'relation' => 'enfant']],
            'autres' => [['name' => 'Personne fictive A', 'relation_detail' => 'Mère']],
            'beneficiary' => ['name' => 'Personne fictive B', 'relation' => 'frère'],
            'paiement' => ['amount' => '', 'method' => 'especes'],
        ], $surcharge);
    }

    public function test_cas_a_par_la_fiche_six_positions_15000_et_matricule(): void
    {
        $this->le('2025-01-10');
        $this->enGestion();
        $this->get('/gestion/adhesions/nouvelle')->assertOk()->assertSee('Frais initial et carence');

        $reponse = $this->post('/gestion/adhesions', $this->fiche());

        $a = Adherent::firstOrFail();
        $reponse->assertRedirect(route('gestion.adherents.show', $a));
        $this->assertSame('MCSD-0001', $a->matricule);
        $this->assertCount(6, $a->activePersons);
        $this->assertSame(15000, app(CompteService::class)->situation($a)->fraisInitialDu);
        $this->assertSame(StatutAdherent::FraisInitialDu, $a->status);
        $this->assertSame('MCSD-0001', $a->user->login);
    }

    public function test_frais_paye_a_l_enregistrement_lance_la_carence(): void
    {
        $this->le('2025-01-10');
        $this->enGestion();
        $this->post('/gestion/adhesions', $this->fiche(['paiement' => ['amount' => '15 000']]));

        $a = Adherent::firstOrFail();
        $this->assertSame(StatutAdherent::EnCarence, $a->status);
        $this->assertSame('2025-03-10', $a->waiting_ends_on->toDateString());
    }

    public function test_cas_q_doublon_signale_a_l_examen_puis_validation(): void
    {
        $existant = $this->adhesion('2025-01-10');
        $ancien = $existant->telephonePrincipal()->number;
        app(AdhesionService::class)->changerTelephone($existant, 'principal', '+2250788888888', null, null);
        $this->le('2026-12-14');
        $demande = app(DemandeService::class)->creer([
            'adherent' => ['last_name' => 'Demandeur', 'first_names' => 'fictif 31', 'birth_date' => '1985-02-02', 'sex' => 'M', 'phone' => $ancien, 'neighbourhood' => '[Quartier]'],
            'persons' => [['name' => 'Conjoint(e) fictif(ve)', 'relation' => 'conjoint']],
            'beneficiary' => ['name' => 'Personne fictive C', 'relation' => 'sœur'],
        ], null);

        $this->enGestion();
        $this->get(route('gestion.demandes.show', $demande))->assertOk()
            ->assertSee('Doublon possible')->assertSee($existant->matricule)->assertSee('ancien numéro');

        $this->get(route('gestion.adhesions.create', ['demande' => $demande->id]))->assertOk()->assertSee('Demandeur');
        $this->post('/gestion/adhesions', $this->fiche([
            'demande_id' => $demande->id,
            'adherent' => ['last_name' => 'Demandeur', 'first_names' => 'fictif 31', 'phone' => '0712345678', 'joined_on' => '2026-12-14'],
            'famille' => [['name' => 'Conjoint(e) fictif(ve)', 'relation' => 'conjoint'], ['name' => ''], ['name' => ''], ['name' => '']],
            'autres' => [['name' => '']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(StatutDemande::Validee, $demande->fresh()->status);
        $this->assertNotNull($demande->fresh()->adherent_id);
    }

    public function test_complement_et_refus_d_une_demande(): void
    {
        $this->le('2026-12-14');
        $d = app(DemandeService::class)->creer(['adherent' => ['last_name' => 'D', 'first_names' => 'f', 'phone' => '+2250700000099'], 'persons' => [], 'beneficiary' => ['name' => 'x', 'relation' => 'y']], null);
        $this->enGestion();

        $this->post(route('gestion.demandes.completer', $d), ['missing_note' => 'date de naissance', 'prevenu' => 'telephone']);
        $this->assertSame(StatutDemande::ACompleter, $d->fresh()->status);
        $this->post(route('gestion.demandes.refuser', $d), ['refusal_reason' => 'inverifiable', 'internal_comment' => 'Numéro injoignable']);
        $this->assertSame(StatutDemande::Refusee, $d->fresh()->status);
        $this->assertDatabaseHas('audit_log', ['action' => 'demande.refusee']);
    }

    public function test_changer_un_numero_garde_l_ancien_et_la_recherche_le_retrouve(): void
    {
        $a = $this->adhesion('2025-01-10');
        $ancien = $a->telephonePrincipal()->number;
        $this->enGestion();

        $this->post(route('gestion.adherents.telephone', $a), ['kind' => 'principal', 'number' => '07 99 99 99 99'])->assertSessionHasNoErrors();

        $this->assertSame('+2250799999999', $a->fresh()->telephonePrincipal()->number);
        $this->assertDatabaseHas('phones', ['number' => $ancien, 'is_current' => false]);
        $this->get('/gestion/adherents?q='.urlencode(tel($ancien)))->assertSee($a->nom_complet);
        $this->get('/gestion/adherents?q='.substr($ancien, -6))->assertSee($a->nom_complet);
        $this->get(route('gestion.adherents.show', $a))->assertSee(tel($ancien));
    }

    public function test_recherche_par_nom_et_matricule_et_filtres(): void
    {
        $actif = $this->adherentActif('2025-01-10');
        $du = $this->adhesion('2026-12-10');
        $this->enGestion();

        $this->get('/gestion/adherents?q='.$actif->matricule)->assertSee($actif->nom_complet)->assertDontSee($du->nom_complet);
        $this->get('/gestion/adherents?filtre=frais_initial_du')->assertSee($du->nom_complet)->assertDontSee($actif->nom_complet);
    }

    public function test_statut_ajout_de_personne_et_ayant_droit_depuis_la_fiche(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->le('2026-12-14');
        $this->enGestion();

        $this->post(route('gestion.adherents.personnes.store', $a), ['name' => 'Sœur fictive', 'relation' => 'autre', 'relation_detail' => 'Sœur', 'declared_on' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame(5000, app(CompteService::class)->situation($a->fresh())->fraisInitialDu);

        $this->post(route('gestion.adherents.ayant-droit', $a), ['name' => 'Nouvel ayant droit', 'relation' => 'fille', 'valid_from' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame('Nouvel ayant droit', $a->fresh()->currentBeneficiary->name);

        $this->post(route('gestion.adherents.statut', $a), ['status' => 'suspendu', 'effective_on' => '2026-12-14', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('gestion.adherents.statut', $a), ['status' => 'suspendu', 'effective_on' => '2026-12-14', 'reason' => 'Décision du bureau'])->assertSessionHasNoErrors();
        $this->assertSame(StatutAdherent::Suspendu, $a->fresh()->status);
    }

    public function test_droits_l_adherent_et_la_consultation_ne_modifient_rien(): void
    {
        $a = $this->adhesion('2025-01-10');

        $this->enGestion($this->compteGestion(Role::Consultation));
        $this->get(route('gestion.adherents.show', $a))->assertOk()->assertDontSee('Changer le statut');
        $this->post(route('gestion.adherents.statut', $a), ['status' => 'suspendu', 'effective_on' => '2026-12-14', 'reason' => 'x'])->assertForbidden();
        $this->get('/gestion/adhesions/nouvelle')->assertForbidden();

        $this->actingAs($a->user);
        $this->post(route('gestion.adherents.statut', $a), ['status' => 'suspendu', 'effective_on' => '2026-12-14', 'reason' => 'x'])->assertForbidden();

        $this->enGestion();
        $this->post(route('gestion.adherents.acces.provisoire', $a), ['identite_verifiee' => '1'])->assertForbidden();
        $this->get(route('gestion.adherents.export'))->assertForbidden();
        $this->assertSame(StatutAdherent::FraisInitialDu, $a->fresh()->status);
    }

    public function test_export_et_consultation_de_la_fiche_journalises(): void
    {
        $a = $this->adhesion('2025-01-10');
        $admin = $this->enGestion($this->admin());

        $this->get(route('gestion.adherents.show', $a))->assertOk();
        $csv = $this->get(route('gestion.adherents.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString($a->matricule, $csv);
        $this->assertDatabaseHas('audit_log', ['action' => 'adherent.consulte', 'subject_id' => $a->id, 'user_id' => $admin->id]);
        $this->assertSame(1, AuditLog::where('action', 'export.adherents')->count());
    }

    public function test_code_provisoire_par_l_administrateur_apres_verification(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->enGestion($this->admin());

        $this->post(route('gestion.adherents.acces.provisoire', $a))->assertSessionHasErrors('identite_verifiee');
        $this->post(route('gestion.adherents.acces.provisoire', $a), ['identite_verifiee' => '1'])->assertSessionHas('code_provisoire');
        $this->assertTrue($a->user->fresh()->pin_temporary);
    }
}
