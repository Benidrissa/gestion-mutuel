<?php

namespace Tests\Unit\Domain;

use App\Enums\StatutDemande;
use App\Models\MembershipRequest;
use App\Services\AdhesionService;
use App\Services\DemandeService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** R11 — Demandes d'adhésion en ligne. */
class R11DemandeTest extends TestCase
{
    private function donnees(string $tel = '+2250712345678'): array
    {
        return [
            'adherent' => ['last_name' => 'Demandeur', 'first_names' => 'fictif 31', 'birth_date' => '1985-02-02', 'sex' => 'M', 'phone' => $tel, 'neighbourhood' => '[Quartier]'],
            'persons' => [['name' => 'Conjoint(e) fictif(ve)', 'relation' => 'conjoint']],
            'beneficiary' => ['name' => 'Personne fictive C', 'relation' => 'sœur'],
        ];
    }

    public function test_reference_da_annee_numero(): void
    {
        $this->le('2026-12-14');
        $d = app(DemandeService::class)->creer($this->donnees(), '127.0.0.1');

        $this->assertMatchesRegularExpression('/^DA-2026-\d{4}$/', $d->reference);
        $this->assertSame(StatutDemande::Nouvelle, $d->status);
    }

    public function test_cas_p_quatrieme_demande_du_jour_refusee(): void
    {
        $this->le('2026-12-14');
        $service = app(DemandeService::class);
        for ($i = 0; $i < 3; $i++) {
            $service->creer($this->donnees(), null);
        }

        try {
            $service->creer($this->donnees(), null);
            $this->fail('La 4e demande doit être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame(
                "Vous avez déjà envoyé 3 demandes aujourd'hui avec ce numéro. Le gestionnaire vous rappellera.",
                $e->errors()['adherent.phone'][0],
            );
        }

        $this->le('2026-12-15');
        $service->creer($this->donnees(), null);
        $this->assertSame(4, MembershipRequest::count(), 'le lendemain, la demande passe');
    }

    public function test_cas_q_numero_dans_l_historique_d_un_adherent(): void
    {
        $a = $this->adhesion('2025-01-10');
        $ancien = $a->telephonePrincipal()->number;
        app(AdhesionService::class)->changerTelephone($a, 'principal', '+2250799999999', null, null);

        $d = app(DemandeService::class)->creer($this->donnees($ancien), null);
        $doublons = app(DemandeService::class)->doublons($d);

        $this->assertNotEmpty($doublons);
        $this->assertStringContainsString($a->matricule, $doublons[0]);
        $this->assertStringContainsString('ancien numéro', $doublons[0]);
    }

    public function test_meme_nom_et_date_de_naissance(): void
    {
        $existant = $this->adhesion('2025-01-10', nom: 'Demandeur');
        $donnees = $this->donnees('+2250711111111');
        $donnees['adherent']['first_names'] = $existant->first_names;
        $donnees['adherent']['birth_date'] = '1980-03-14';

        $doublons = app(DemandeService::class)->doublons(app(DemandeService::class)->creer($donnees, null));

        $this->assertTrue(collect($doublons)->contains(fn ($m) => str_contains($m, 'Même nom et même date de naissance')));
    }

    public function test_p18_archivage_apres_30_jours_sans_action(): void
    {
        $this->le('2026-11-01');
        $d = app(DemandeService::class)->creer($this->donnees(), null);

        $this->assertSame(0, app(DemandeService::class)->archiverAnciennes(CarbonImmutable::parse('2026-11-30')));
        $this->assertSame(1, app(DemandeService::class)->archiverAnciennes(CarbonImmutable::parse('2026-12-02')));
        $this->assertSame(StatutDemande::Archivee, $d->fresh()->status);
    }

    public function test_la_validation_cree_l_adhesion_et_le_matricule(): void
    {
        $this->le('2026-12-14');
        $d = app(DemandeService::class)->creer($this->donnees(), null);
        $form = app(DemandeService::class)->versFormulaire($d);

        $adherent = app(AdhesionService::class)->creer([
            'adherent' => array_merge($form['adherent'], ['phone' => $d->phone, 'second_phone' => null, 'joined_on' => '2026-12-14']),
            'famille' => array_map(fn ($p) => ['name' => $p['name'], 'relation' => $p['relation']], $form['famille']),
            'autres' => [],
            'beneficiary' => $form['beneficiary'],
        ], $this->compteGestion(), $d);

        $this->assertMatchesRegularExpression('/^MCSD-\d{4}$/', $adherent->matricule);
        $this->assertSame(StatutDemande::Validee, $d->fresh()->status);
        $this->assertSame($adherent->id, $d->fresh()->adherent_id);
        $this->assertSame($adherent->matricule, $adherent->user->login);
    }
}
