<?php

namespace Tests\Unit\Domain;

use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Services\AppelService;
use App\Services\CompteService;
use App\Services\StatutService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** R10 — Changements de statut. */
class R10StatutTest extends TestCase
{
    public function test_parti_arrieres_toujours_dus_personnes_retirees_historique_et_journal(): void
    {
        $a = $this->adherentActif('2025-01-10');
        app(AppelService::class)->lancer($this->decesFictif('2026-09-01'), 1000, $this->gestionnaire());
        $this->le('2026-12-12');
        $gestionnaire = $this->compteGestion();
        $this->actingAs($gestionnaire);

        app(StatutService::class)->changer($a, StatutAdherent::Parti, CarbonImmutable::parse('2026-12-12'), 'Démission par courrier', $gestionnaire);

        $a->refresh();
        $this->assertSame(StatutAdherent::Parti, $a->status);
        $this->assertSame(6000, app(CompteService::class)->situation($a)->arrieres, 'les arriérés restent dus');
        $this->assertSame(0, $a->persons()->where('status', StatutPersonne::Active->value)->count());
        $this->assertSame('Démission par courrier', $a->statusHistory()->first()->reason);
        $this->assertDatabaseHas('audit_log', ['action' => 'adherent.statut_change', 'user_id' => $gestionnaire->id]);
    }

    public function test_motif_obligatoire(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->expectException(ValidationException::class);
        app(StatutService::class)->changer($a, StatutAdherent::Suspendu, CarbonImmutable::today(), '  ', null);
    }

    public function test_decede_ferme_l_acces(): void
    {
        $a = $this->adherentActif('2025-01-10');
        app(StatutService::class)->changer($a, StatutAdherent::Decede, CarbonImmutable::today(), 'Décès', null);

        $this->assertFalse($a->user->fresh()->is_active);
    }
}
