<?php

namespace Tests;

use App\Domain\Parametres\Parametres;
use App\Enums\ModePaiement;
use App\Enums\ObjetPaiement;
use App\Enums\Role;
use App\Models\Adherent;
use App\Models\Death;
use App\Models\Person;
use App\Models\User;
use App\Services\AdhesionService;
use App\Services\DecesService;
use App\Services\PaiementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    private static int $telephone = 0;

    protected function setUp(): void
    {
        parent::setUp();
        app(Parametres::class)->oublier();
    }

    /** Se place à une date (le planificateur et les services lisent « aujourd'hui »). */
    protected function le(string $date): CarbonImmutable
    {
        $this->travelTo(CarbonImmutable::parse($date)->setTime(10, 0));

        return CarbonImmutable::parse($date);
    }

    protected function compteGestion(Role $role = Role::Gestionnaire, string $pin = '258036', bool $totp = true): User
    {
        return User::create([
            'role' => $role,
            'name' => $role->libelle().' fictif',
            'login' => $role->value.'-'.uniqid(),
            'email' => $role->value.uniqid().'@exemple.com',
            'pin_hash' => Hash::make($pin),
            'activated_at' => now(),
            'totp_secret' => $totp ? 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP' : null,
            'totp_enabled_at' => $totp ? now() : null,
            'is_active' => true,
        ]);
    }

    /** Compte de gestion connecté, double vérification faite. */
    protected function enGestion(?User $user = null): User
    {
        $user ??= $this->compteGestion();
        $this->actingAs($user)->withSession(['totp_verifie' => $user->id]);

        return $user;
    }

    protected function gestionnaire(): User
    {
        return $this->compteGestion(Role::Gestionnaire);
    }

    protected function admin(): User
    {
        return $this->compteGestion(Role::Admin);
    }

    /**
     * Adhérent fictif. Par défaut, le cas A : adhérent principal + conjointe + 3 enfants + sa mère.
     */
    protected function adhesion(string $date = '2025-01-10', ?int $enfants = 3, bool $conjoint = true, array $autres = ['Mère'], ?string $email = null, ?string $nom = null): Adherent
    {
        $this->le($date);
        $famille = [];
        if ($conjoint) {
            $famille[] = ['name' => 'Conjoint(e) fictif(ve)', 'relation' => 'conjoint'];
        }
        for ($i = 1; $i <= (int) $enfants; $i++) {
            $famille[] = ['name' => "Enfant fictif {$i}", 'relation' => 'enfant'];
        }

        return app(AdhesionService::class)->creer([
            'adherent' => [
                'last_name' => $nom ?? 'Adhérent', 'first_names' => 'fictif '.(++self::$telephone),
                'birth_date' => '1980-03-14', 'sex' => 'M',
                'phone' => '+22507'.str_pad((string) self::$telephone, 8, '0', STR_PAD_LEFT),
                'email' => $email, 'neighbourhood' => '[Quartier]', 'joined_on' => $date,
            ],
            'famille' => $famille,
            'autres' => array_map(fn ($lien, $i) => ['name' => "Personne fictive {$i}", 'relation_detail' => $lien], $autres, array_keys($autres)),
            'beneficiary' => ['name' => 'Personne fictive B', 'relation' => 'frère', 'phone' => '+2250700009999'],
        ], null);
    }

    protected function payer(Adherent $adherent, int $montant, string $date, ObjetPaiement $objet = ObjetPaiement::Contribution): void
    {
        $this->le($date);
        app(PaiementService::class)->enregistrer($adherent, $montant, $objet, ModePaiement::Especes, CarbonImmutable::parse($date), null);
    }

    /** Adhérent actif (frais payé il y a longtemps), avec les personnes demandées. */
    protected function adherentActif(string $adhesion = '2025-01-10', ?int $enfants = 3, bool $conjoint = true, array $autres = ['Mère']): Adherent
    {
        $a = $this->adhesion($adhesion, $enfants, $conjoint, $autres);
        $this->payer($a, app(\App\Services\CompteService::class)->situation($a)->fraisInitialDu, $adhesion, ObjetPaiement::FraisInitial);
        $this->le(CarbonImmutable::parse($adhesion)->addMonths(3)->toDateString());
        app(\App\Services\TachesQuotidiennes::class)->executer();

        return $a->fresh();
    }

    /** Décès d'une personne d'un autre adhérent, pour pouvoir lancer un appel. */
    protected function decesFictif(string $date): Death
    {
        $autre = $this->adherentActif(CarbonImmutable::parse($date)->subYear()->toDateString(), 0, false, []);
        $this->le($date);
        $personne = $autre->principalPerson;

        return app(DecesService::class)->declarer($personne, CarbonImmutable::parse($date), null, null);
    }

    protected function personne(Adherent $adherent, string $nom): Person
    {
        return $adherent->persons()->where('last_name', $nom)->firstOrFail();
    }
}
