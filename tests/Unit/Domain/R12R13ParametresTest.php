<?php

namespace Tests\Unit\Domain;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Models\Setting;
use App\Services\AppelService;
use App\Support\References;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** R12 — Paramètres datés ; R13 — Matricule. */
class R12R13ParametresTest extends TestCase
{
    public function test_cas_k_value_at(): void
    {
        app(Parametres::class)->definir(Parametre::FraisParPersonne, 6000, '2027-06-01');

        $this->assertSame(5000, Setting::valueAt('frais_par_personne', '2027-05-31'));
        $this->assertSame(6000, Setting::valueAt('frais_par_personne', '2027-06-01'));
    }

    public function test_cas_j_montant_propose_selon_la_date_du_lancement(): void
    {
        $p = app(Parametres::class);
        $p->definir(Parametre::MontantParPosition, 1000, '2026-01-01');
        $p->definir(Parametre::MontantParPosition, 1500, '2027-03-01');

        $appels = app(AppelService::class);
        $this->assertSame(1000, $appels->apercu(null, null, CarbonImmutable::parse('2027-02-15'))['montant']);
        $this->assertSame(1500, $appels->apercu(null, null, CarbonImmutable::parse('2027-03-05'))['montant']);
    }

    public function test_historique_conserve(): void
    {
        app(Parametres::class)->definir(Parametre::DelaiPaiementJours, 21, '2027-01-01');

        $this->assertCount(2, app(Parametres::class)->historique(Parametre::DelaiPaiementJours));
        $this->assertSame(18, Setting::valueAt('delai_paiement_jours', '2026-12-31'));
    }

    public function test_r13_matricule_sequentiel_jamais_reutilise(): void
    {
        $this->assertSame('MCSD-0001', References::matricule());
        $this->assertSame('MCSD-0002', References::matricule());
        References::reserverMatricule('MCSD-0040'); // reprise d'un matricule existant (P17)
        $this->assertSame('MCSD-0041', References::matricule());
    }

    public function test_r13_le_matricule_ne_change_pas_avec_le_telephone(): void
    {
        $a = $this->adhesion('2025-01-10');
        $matricule = $a->matricule;
        app(\App\Services\AdhesionService::class)->changerTelephone($a, 'principal', '+2250788888888', null, null);

        $this->assertSame($matricule, $a->fresh()->matricule);
        $this->assertSame($matricule, $a->user->login);
    }
}
