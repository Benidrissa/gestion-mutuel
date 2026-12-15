<?php

namespace Tests\Unit\Domain;

use App\Domain\Adhesion\FraisInitial;
use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\Relation;
use App\Enums\TypeMouvement;
use App\Services\AdhesionService;
use App\Services\CompteService;
use Tests\TestCase;

/** R2 — Frais initial. */
class R02FraisInitialTest extends TestCase
{
    public function test_cas_a_frais_initial_15000(): void
    {
        $a = $this->adhesion('2025-01-10');

        $frais = app(CompteService::class)->fraisInitial($a);
        $this->assertSame(15000, $frais['total']);
        $this->assertSame([5000, 5000, 5000], $frais['lignes']->map(fn ($l) => $l['entree']->debit)->all());
        $this->assertSame(15000, app(CompteService::class)->situation($a)->fraisInitialDu);
    }

    public function test_cas_a_calcul_pur(): void
    {
        $lignes = FraisInitial::adhesion(4, ['Personne fictive A (mère)'], 5000, 5000);

        $this->assertSame(15000, FraisInitial::total($lignes));
        $this->assertSame(6, FraisInitial::positions($lignes));
    }

    public function test_p2_adherent_inclus_dans_le_forfait_si_parametre(): void
    {
        $this->assertSame(10000, FraisInitial::total(FraisInitial::adhesion(4, ['mère'], 5000, 5000, true)));
        $this->assertSame(5000, FraisInitial::total(FraisInitial::adhesion(0, [], 5000, 5000, true)), 'sans famille, l\'adhérent paie ses frais');
    }

    public function test_p10_ajouts_apres_adhesion(): void
    {
        $this->assertSame(5000, FraisInitial::ajout(Relation::Autre, true, 5000, 5000));
        $this->assertSame(0, FraisInitial::ajout(Relation::Enfant, true, 5000, 5000));
        $this->assertSame(5000, FraisInitial::ajout(Relation::Conjoint, false, 5000, 5000));
    }

    public function test_p10_enfant_ajoute_a_une_famille_deja_payee_ne_paie_rien(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->le('2026-02-01');
        $p = app(AdhesionService::class)->ajouterPersonne($a, ['name' => 'Enfant fictif 4', 'relation' => 'enfant', 'declared_on' => '2026-02-01'], null);

        $this->assertSame(0, app(CompteService::class)->situation($a->fresh())->fraisInitialDu);
        $this->assertSame('2026-02-01', $p->initial_fee_paid_on->toDateString(), 'carence à partir de la déclaration');
        $this->assertSame('2026-04-01', $p->waiting_ends_on->toDateString());
    }

    public function test_cas_k_le_frais_applique_est_celui_de_la_date_de_declaration(): void
    {
        $a = $this->adherentActif('2025-01-10', 0, false, []);
        app(Parametres::class)->definir(Parametre::FraisParPersonne, 6000, '2027-06-01');
        $service = app(AdhesionService::class);

        $this->le('2027-05-31');
        $service->ajouterPersonne($a, ['name' => 'Sœur fictive', 'relation' => 'autre', 'relation_detail' => 'Sœur', 'declared_on' => '2027-05-31'], null);
        $this->le('2027-06-01');
        $service->ajouterPersonne($a, ['name' => 'Frère fictif', 'relation' => 'autre', 'relation_detail' => 'Frère', 'declared_on' => '2027-06-01'], null);

        $dus = $a->ledgerEntries()->where('type', TypeMouvement::FraisInitial->value)->orderBy('id')->pluck('debit')->all();
        $this->assertSame([5000, 5000, 6000], $dus, 'la somme déjà due (5 000 F de l\'adhésion) ne change pas');
    }
}
