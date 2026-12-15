<?php

namespace Tests\Feature;

use App\Enums\StatutAdherent;
use App\Models\Adherent;
use App\Models\Call;
use App\Models\MembershipRequest;
use App\Models\User;
use Database\Seeders\DonneesFictivesSeeder;
use Tests\TestCase;

/** Le jeu de données fictives (démonstration, essais) se construit avec les vrais services et les vrais droits. */
class DonneesFictivesTest extends TestCase
{
    public function test_le_jeu_de_donnees_fictives_se_construit(): void
    {
        $this->seed(DonneesFictivesSeeder::class);

        $this->assertSame(28, Adherent::count());
        $this->assertSame(3, Call::count());
        $this->assertSame(4, MembershipRequest::count());
        $this->assertSame(1, Adherent::where('status', StatutAdherent::Decede->value)->count());
        $this->assertSame(['admin', 'gestionnaire', 'tresorier'], User::whereIn('login', ['admin', 'gestionnaire', 'tresorier'])->orderBy('login')->pluck('login')->all());
    }
}
