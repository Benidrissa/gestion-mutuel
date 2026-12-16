<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ActivationToken;
use App\Models\EmailQueueItem;
use App\Models\PinResetToken;
use App\Models\User;
use App\Services\AccesService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Lot 2 — Authentification. */
class Lot2AuthentificationTest extends TestCase
{
    private function adherentAvecPin(string $pin = '2580', ?string $email = null): User
    {
        $a = $this->adhesion('2025-01-10', email: $email);
        $user = $a->user;
        $user->forceFill(['pin_hash' => Hash::make($pin), 'activated_at' => now()])->save();

        return $user;
    }

    private function connecter(string $login, string $pin, array $extra = [])
    {
        return $this->post('/connexion', ['login' => $login, 'pin' => $pin] + $extra);
    }

    public function test_connexion_par_matricule_ou_e_mail(): void
    {
        $user = $this->adherentAvecPin('2580', 'adherent@exemple.com');

        $this->connecter($user->login, '2580')->assertRedirect(route('espace.accueil'));
        $this->assertAuthenticatedAs($user);
        $this->post('/deconnexion');
        $this->connecter('ADHERENT@exemple.com', '2580')->assertRedirect(route('espace.accueil'));
    }

    public function test_message_neutre_que_le_matricule_existe_ou_non(): void
    {
        $user = $this->adherentAvecPin();

        $this->connecter($user->login, '9999')->assertSessionHasErrors(['login' => AccesService::MESSAGE_NEUTRE]);
        $this->connecter('MCSD-9999', '9999')->assertSessionHasErrors(['login' => AccesService::MESSAGE_NEUTRE]);
        $this->assertGuest();
    }

    public function test_cinq_erreurs_bloquent_15_minutes_trois_blocages_exigent_l_administrateur(): void
    {
        $user = $this->adherentAvecPin();
        $this->le('2026-12-14 08:00');

        for ($blocage = 1; $blocage <= 3; $blocage++) {
            for ($i = 0; $i < 5; $i++) {
                $this->connecter($user->login, '9999');
            }
            $user->refresh();
            $this->assertSame($blocage, $user->lock_count);
            $this->connecter($user->login, '2580')->assertSessionHasErrors('login');
            $this->assertGuest();
            if ($blocage < 3) {
                $this->travel(16)->minutes();
            }
        }

        $this->assertTrue($user->fresh()->blocked_by_admin);
        $this->travel(2)->hours();
        $this->connecter($user->login, '2580')->assertSessionHasErrors(['login' => "Accès bloqué après plusieurs blocages successifs. Contactez le gestionnaire pour le débloquer."]);

        app(AccesService::class)->debloquer($user->fresh(), $this->admin());
        $this->connecter($user->login, '2580')->assertRedirect(route('espace.accueil'));
        $this->assertSame(0, $user->fresh()->lock_count, 'compteurs remis à zéro après une connexion réussie');
    }

    public function test_un_identifiant_inconnu_est_bloque_de_la_meme_facon(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->connecter('MCSD-4242', '9999');
        }
        $this->connecter('MCSD-4242', '9999')->assertSessionHasErrors('login');
        $this->assertStringContainsString('Trop d', session('errors')->first('login'));
    }

    public function test_codes_interdits_refuses_avec_un_message_clair(): void
    {
        $user = $this->adherentAvecPin('2580');
        $this->actingAs($user);

        $this->post('/espace/compte/code-pin', ['pin_actuel' => '2580', 'pin' => '1234', 'pin_confirmation' => '1234'])
            ->assertSessionHasErrors(['pin' => 'Ce code est trop simple : évitez les suites (1234, 4321, 2345…).']);
        $this->post('/espace/compte/code-pin', ['pin_actuel' => '2580', 'pin' => '1403', 'pin_confirmation' => '1403'])
            ->assertSessionHasErrors(['pin' => 'Ce code ressemble à votre date de naissance : choisissez-en un autre.']);
        $this->post('/espace/compte/code-pin', ['pin_actuel' => '2580', 'pin' => '2580', 'pin_confirmation' => '2580'])
            ->assertSessionHasErrors(['pin' => "Choisissez un code différent de l'ancien."]);
        $this->post('/espace/compte/code-pin', ['pin_actuel' => '2580', 'pin' => '8462', 'pin_confirmation' => '8462'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('8462', $user->fresh()->pin_hash));
    }

    public function test_gestionnaire_sans_double_verification_n_ouvre_aucune_page_de_gestion(): void
    {
        $gestionnaire = $this->compteGestion(Role::Gestionnaire, '258036', totp: false);

        $this->connecter($gestionnaire->login, '258036')->assertRedirect(route('totp'));
        $this->get('/gestion')->assertRedirect(route('totp'));
        $this->get('/double-verification')->assertOk()->assertSee('activer la double vérification');

        $secret = session('totp_secret_temp');
        $this->post('/double-verification/activation', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect(route('totp.codes'));
        $this->get(route('totp.codes'))->assertOk()->assertSee('Vos codes de secours');
        $this->get('/gestion')->assertOk();
        $this->assertSame(8, $gestionnaire->recoveryCodes()->count());
    }

    public function test_code_totp_a_chaque_connexion_et_pas_de_rejeu(): void
    {
        $gestionnaire = $this->compteGestion();
        $this->connecter($gestionnaire->login, '258036');
        $this->get('/gestion')->assertRedirect(route('totp'));

        $code = (new Google2FA)->getCurrentOtp($gestionnaire->totp_secret);
        $this->post('/double-verification', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/double-verification', ['code' => $code])->assertRedirect(route('gestion.accueil'));
        $this->get('/gestion')->assertOk();

        $this->post('/deconnexion');
        $this->connecter($gestionnaire->login, '258036');
        $this->post('/double-verification', ['code' => $code])->assertSessionHasErrors('code'); // même code : rejeu refusé
    }

    public function test_code_de_secours_utilisable_une_fois(): void
    {
        $gestionnaire = $this->compteGestion();
        $codes = app(AccesService::class)->nouveauxCodesSecours($gestionnaire);

        $this->connecter($gestionnaire->login, '258036');
        $this->post('/double-verification', ['code_secours' => $codes[0]])->assertRedirect(route('gestion.accueil'));
        $this->post('/deconnexion');
        $this->connecter($gestionnaire->login, '258036');
        $this->post('/double-verification', ['code_secours' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_code_pin_oublie_lien_30_minutes_usage_unique(): void
    {
        $user = $this->adherentAvecPin('2580', 'adherent@exemple.com');

        $this->post('/code-pin-oublie', ['login' => 'MCSD-9999'])->assertSessionHas('ok');
        $messageInconnu = session('ok');
        $this->post('/code-pin-oublie', ['login' => $user->login])->assertSessionHas('ok', $messageInconnu);

        $email = EmailQueueItem::where('to_address', 'adherent@exemple.com')->latest('id')->firstOrFail();
        preg_match('#/code-pin/nouveau/(\S+)#', $email->body, $m);
        $jeton = $m[1];
        $this->assertDatabaseMissing('pin_reset_tokens', ['token_hash' => $jeton]);

        $this->get("/code-pin/nouveau/{$jeton}")->assertOk()->assertSee('Choisissez un nouveau code PIN');
        $this->post("/code-pin/nouveau/{$jeton}", ['pin' => '8462', 'pin_confirmation' => '8462'])->assertRedirect(route('espace.accueil'));
        $this->assertTrue(Hash::check('8462', $user->fresh()->pin_hash));
        $this->post('/deconnexion');
        $this->get("/code-pin/nouveau/{$jeton}")->assertSee('Ce lien n’est plus valable');
    }

    public function test_lien_expire_apres_30_minutes(): void
    {
        $user = $this->adherentAvecPin('2580', 'adherent@exemple.com');
        $this->post('/code-pin-oublie', ['login' => $user->login]);
        preg_match('#/code-pin/nouveau/(\S+)#', EmailQueueItem::latest('id')->first()->body, $m);

        $this->travel(31)->minutes();
        $this->get("/code-pin/nouveau/{$m[1]}")->assertSee('Ce lien n’est plus valable');
    }

    public function test_activation_par_lien_choix_du_premier_code(): void
    {
        $a = $this->adhesion('2025-01-10', email: 'nouveau@exemple.com');
        app(AccesService::class)->envoyerActivation($a->user, null);
        preg_match('#/activation/(\S+)#', EmailQueueItem::where('to_address', 'nouveau@exemple.com')->latest('id')->first()->body, $m);

        $this->post("/activation/{$m[1]}", ['pin' => '8462', 'pin_confirmation' => '8462'])->assertRedirect(route('espace.accueil'));
        $this->assertNotNull($a->user->fresh()->activated_at);
        $this->assertSame(1, EmailQueueItem::where('to_address', 'nouveau@exemple.com')->where('subject', 'Votre code PIN a été modifié')->count(), 'e-mail de confirmation');
    }

    public function test_code_provisoire_48_heures_a_changer_a_la_premiere_connexion(): void
    {
        $a = $this->adhesion('2025-01-10');
        $code = app(AccesService::class)->genererCodeProvisoire($a->user, $this->admin());

        $this->connecter($a->matricule, $code)->assertRedirect(route('pin.changer'));
        $this->get('/espace')->assertRedirect(route('pin.changer'));
        $this->post('/code-pin/changer', ['pin' => '8462', 'pin_confirmation' => '8462'])->assertRedirect(route('espace.accueil'));
        $this->get('/espace')->assertOk();

        $autre = $this->adhesion('2025-01-11');
        $code2 = app(AccesService::class)->genererCodeProvisoire($autre->user, $this->admin());
        $this->post('/deconnexion');
        $this->travel(49)->hours();
        $this->connecter($autre->matricule, $code2)->assertSessionHasErrors('login');
    }

    public function test_code_provisoire_d_un_adherent_par_le_gestionnaire_ou_l_administrateur(): void
    {
        $a = $this->adhesion('2025-01-10');
        $this->assertMatchesRegularExpression('/^\d{6}$/', app(AccesService::class)->genererCodeProvisoire($a->user, $this->gestionnaire()));
        $this->assertMatchesRegularExpression('/^\d{6}$/', app(AccesService::class)->genererCodeProvisoire($a->user, $this->admin()));

        foreach ([[$a->user, $this->compteGestion(Role::Consultation)], [$this->compteGestion(Role::Consultation), $this->gestionnaire()]] as [$cible, $par]) {
            try {
                app(AccesService::class)->genererCodeProvisoire($cible, $par);
                $this->fail('Code provisoire refusé : consultation, ou compte de gestion visé par un gestionnaire.');
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
    }

    public function test_espaces_separes_par_role(): void
    {
        $adherent = $this->adherentAvecPin();
        $this->actingAs($adherent)->get('/gestion')->assertForbidden();

        $gestionnaire = $this->compteGestion();
        $this->actingAs($gestionnaire)->get('/espace')->assertForbidden();
    }

    public function test_rester_connecte_seulement_pour_l_adherent(): void
    {
        $user = $this->adherentAvecPin();
        $reponse = $this->connecter($user->login, '2580', ['rester_connecte' => '1']);
        $cookie = collect($reponse->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $cookie->getExpiresTime(), 120);

        $this->post('/deconnexion');
        $gestion = $this->compteGestion();
        $reponse = $this->connecter($gestion->login, '258036', ['rester_connecte' => '1']);
        $this->assertNull(collect($reponse->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_') && $c->getExpiresTime() > time()));
    }

    public function test_aucun_jeton_ni_code_en_clair_en_base(): void
    {
        $user = $this->adherentAvecPin('2580', 'adherent@exemple.com');
        $this->post('/code-pin-oublie', ['login' => $user->login]);
        preg_match('#/code-pin/nouveau/(\S+)#', EmailQueueItem::latest('id')->first()->body, $m);

        $base = json_encode(DB::table('pin_reset_tokens')->get()).json_encode(DB::table('users')->get()).json_encode(DB::table('audit_log')->get());
        $this->assertStringNotContainsString($m[1], $base);
        $this->assertStringNotContainsString('"2580"', $base);
        $this->assertSame(hash('sha256', $m[1]), PinResetToken::first()->token_hash);
    }

    public function test_commande_creation_du_premier_administrateur(): void
    {
        $this->artisan('mcsd:create-admin')
            ->expectsQuestion('Nom affiché', 'Administrateur principal')
            ->expectsQuestion('Identifiant de connexion', 'admin')
            ->expectsQuestion('Adresse e-mail (pour le lien « code PIN oublié »)', 'admin@exemple.com')
            ->expectsQuestion('Code PIN (au moins 6 chiffres)', '258036')
            ->expectsQuestion('Confirmez le code PIN', '258036')
            ->assertExitCode(0);

        $admin = User::where('login', 'admin')->firstOrFail();
        $this->assertTrue($admin->estAdmin());
        $this->assertFalse($admin->totpActive(), 'double vérification à activer à la première connexion');
        $this->connecter('admin', '258036')->assertRedirect(route('totp'));
    }

    public function test_commande_creation_de_l_administrateur_avec_un_code_provisoire(): void
    {
        $this->artisan('mcsd:create-admin', ['--nom' => 'Admin Fictif', '--identifiant' => 'admin-fictif', '--email' => 'Admin@Exemple.com', '--code-provisoire' => true])
            ->expectsOutputToContain('Code provisoire, valable 48 heures')
            ->assertExitCode(0);

        $admin = User::where('login', 'admin-fictif')->firstOrFail();
        $this->assertTrue($admin->estAdmin());
        $this->assertTrue($admin->pin_temporary, 'code à changer à la première connexion');
        $this->assertSame('admin@exemple.com', $admin->email);
        $this->assertTrue($admin->pin_expires_at->between(now()->addHours(47), now()->addHours(49)));
        $this->assertDatabaseHas('audit_log', ['action' => 'user.created']);
        $this->assertFalse($admin->totpActive());
    }
}
