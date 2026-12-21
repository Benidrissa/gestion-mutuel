<?php

namespace Tests\Feature;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Models\AuditLog;
use App\Models\KnownDevice;
use App\Models\PinResetToken;
use App\Models\User;
use App\Services\AccesService;
use App\Services\AppareilService;
use App\Services\SauvegardeService;
use App\Services\TachesQuotidiennes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Appareils mémorisés (06-securite.md, 6.1 et 6.2) : le code PIN, et la double vérification pour
 * la gestion, ne sont demandés qu'à la première connexion sur un appareil.
 */
class AppareilsMemorisesTest extends TestCase
{
    private function adherentAvecPin(string $pin = '2580'): User
    {
        $user = $this->adhesion('2025-01-10')->user;
        $user->forceFill(['pin_hash' => Hash::make($pin), 'activated_at' => now()])->save();

        return $user;
    }

    private function connecter(User $user, string $pin, bool $rester = true): TestResponse
    {
        return $this->suivre($this->post('/connexion', ['login' => $user->login, 'pin' => $pin] + ($rester ? ['rester_connecte' => '1'] : [])));
    }

    private function doubleVerification(User $user): TestResponse
    {
        return $this->suivre($this->post('/double-verification', ['code' => (new Google2FA)->getCurrentOtp($user->totp_secret)]));
    }

    /**
     * Le navigateur garde, ou efface, le cookie d'appareil reçu dans la réponse. (Entre deux
     * requêtes d'un même test, Laravel garde les cookies en attente : on les vide.)
     */
    private function suivre(TestResponse $reponse): TestResponse
    {
        $cookie = $reponse->getCookie(AppareilService::COOKIE);
        if ($cookie !== null) {
            if ($cookie->getValue() === '' || $cookie->getExpiresTime() < now()->getTimestamp()) {
                unset($this->defaultCookies[AppareilService::COOKIE]);
            } else {
                $this->withCookie(AppareilService::COOKIE, $cookie->getValue());
            }
        }
        Cookie::flushQueuedCookies();

        return $reponse;
    }

    private function cookieAppareil(): ?string
    {
        return $this->defaultCookies[AppareilService::COOKIE] ?? null;
    }

    /** La session du site a expiré (30 minutes sans activité) ; le navigateur a gardé ses cookies. */
    private function sessionExpiree(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
    }

    /** Un autre appareil : ni session, ni cookie. */
    private function autreAppareil(?string $cookie = null): void
    {
        $this->sessionExpiree();
        unset($this->defaultCookies[AppareilService::COOKIE]);
        if ($cookie !== null) {
            $this->withCookie(AppareilService::COOKIE, $cookie);
        }
    }

    public function test_la_page_de_connexion_propose_de_rester_connecte_case_cochee(): void
    {
        $html = $this->get('/connexion')->assertOk()->assertSee('Rester connecté sur cet appareil')->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*name="rester_connecte"[^>]*\schecked/', $html);
    }

    public function test_adherent_le_code_pin_n_est_demande_qu_a_la_premiere_connexion_sur_l_appareil(): void
    {
        $user = $this->adherentAvecPin();

        $reponse = $this->connecter($user, '2580')->assertRedirect(route('espace.accueil'));
        $cookie = $reponse->getCookie(AppareilService::COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(now()->addDays(90)->getTimestamp(), $cookie->getExpiresTime(), 120);

        // Le jeton n'est pas en base : seule son empreinte y est.
        $appareil = KnownDevice::sole();
        [$id, $jeton] = explode('|', $this->cookieAppareil());
        $this->assertSame($appareil->id, (int) $id);
        $this->assertSame(hash('sha256', $jeton), $appareil->token_hash);
        $this->assertSame($user->id, $appareil->user_id);

        $this->sessionExpiree();
        $this->get('/espace')->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, KnownDevice::count(), 'le même appareil, pas un second');
    }

    public function test_sans_rester_connecte_l_appareil_n_est_pas_memorise(): void
    {
        $user = $this->adherentAvecPin();

        $this->connecter($user, '2580', rester: false)->assertRedirect(route('espace.accueil'));
        $this->assertNull($this->cookieAppareil());
        $this->assertSame(0, KnownDevice::count());

        $this->sessionExpiree();
        $this->get('/espace')->assertRedirect(route('connexion'));
        $this->assertGuest();
    }

    public function test_gestion_code_pin_et_double_verification_seulement_a_la_premiere_connexion_sur_l_appareil(): void
    {
        $gestionnaire = $this->compteGestion();

        $this->connecter($gestionnaire, '258036')->assertRedirect(route('totp'));
        $this->assertSame(0, KnownDevice::count(), 'pas avant la double vérification');
        $this->assertNull($this->cookieAppareil());
        $this->get('/double-verification')->assertOk()->assertSee('cet appareil sera mémorisé');

        $this->doubleVerification($gestionnaire)->assertRedirect(route('gestion.accueil'));
        $this->assertSame($gestionnaire->id, KnownDevice::sole()->user_id);
        $this->assertNotNull($this->cookieAppareil());

        $this->sessionExpiree();
        $this->get('/gestion')->assertOk();
        $this->assertAuthenticatedAs($gestionnaire);

        // Inscrit au journal, sans le jeton.
        $ligne = AuditLog::where('action', 'acces.appareil_memorise')->sole();
        $this->assertSame($gestionnaire->id, $ligne->user_id);
        $this->assertStringNotContainsString(explode('|', $this->cookieAppareil())[1], json_encode($ligne->getAttributes()));
    }

    public function test_gestion_sans_rester_connecte_les_codes_sont_redemandes(): void
    {
        $gestionnaire = $this->compteGestion();
        $this->connecter($gestionnaire, '258036', rester: false);
        $this->doubleVerification($gestionnaire)->assertRedirect(route('gestion.accueil'));
        $this->assertSame(0, KnownDevice::count());

        $this->sessionExpiree();
        $this->get('/gestion')->assertRedirect(route('connexion'));
    }

    public function test_un_cookie_invente_modifie_ou_d_un_autre_compte_ne_connecte_personne(): void
    {
        $user = $this->adherentAvecPin();
        $this->connecter($user, '2580');
        $id = KnownDevice::sole()->id;

        foreach (["{$id}|".str_repeat('a', 64), '999999|'.str_repeat('a', 64), 'n-importe-quoi', "{$id}"] as $faux) {
            $this->autreAppareil($faux);
            $reponse = $this->get('/espace')->assertRedirect(route('connexion'));
            $this->assertGuest();
            $this->assertLessThan(now()->getTimestamp(), $reponse->getCookie(AppareilService::COOKIE)->getExpiresTime(), 'le cookie refusé est effacé');
        }
        $this->assertSame(1, KnownDevice::count(), "un mauvais jeton ne fait pas oublier l'appareil");
    }

    public function test_se_deconnecter_fait_oublier_l_appareil(): void
    {
        $user = $this->adherentAvecPin();
        $this->connecter($user, '2580');
        $ancien = $this->cookieAppareil();

        $this->suivre($this->post('/deconnexion'))->assertRedirect(route('connexion'));
        $this->assertNull($this->cookieAppareil());
        $this->assertSame(0, KnownDevice::count());

        // Même avec une copie de l'ancien cookie, le code PIN est redemandé.
        $this->autreAppareil($ancien);
        $this->get('/espace')->assertRedirect(route('connexion'));
        $this->assertGuest();
    }

    public function test_gestion_apres_deconnexion_la_double_verification_est_redemandee(): void
    {
        $gestionnaire = $this->compteGestion();
        $this->connecter($gestionnaire, '258036');
        $this->doubleVerification($gestionnaire);
        $this->suivre($this->post('/deconnexion'));

        $this->connecter($gestionnaire, '258036')->assertRedirect(route('totp'));
        $this->get('/gestion')->assertRedirect(route('totp'));
    }

    public function test_code_pin_reinitialise_tous_les_appareils_oublies_et_les_sessions_fermees(): void
    {
        $user = $this->adherentAvecPin();
        $this->connecter($user, '2580');
        $this->get('/espace')->assertOk();

        // Téléphone perdu : le gestionnaire donne un code provisoire.
        app(AccesService::class)->genererCodeProvisoire($user->fresh(), $this->gestionnaire());
        $this->assertSame(0, KnownDevice::count());

        // La session restée ouverte sur l'appareil se ferme à la page suivante.
        $this->suivre($this->get('/espace'))->assertRedirect(route('connexion'))->assertSessionHas('erreur');
        $this->assertGuest();
        $this->assertNull($this->cookieAppareil());
    }

    public function test_changer_son_code_pin_garde_cet_appareil_et_oublie_les_autres(): void
    {
        $user = $this->adherentAvecPin();
        $this->connecter($user, '2580');
        $premier = $this->cookieAppareil();

        $this->autreAppareil();
        $this->connecter($user, '2580');
        $second = $this->cookieAppareil();
        $this->assertSame(2, KnownDevice::count());

        $this->suivre($this->post('/espace/compte/code-pin', ['pin_actuel' => '2580', 'pin' => '8462', 'pin_confirmation' => '8462']))->assertSessionHasNoErrors();
        $this->assertSame(1, KnownDevice::count());
        $this->assertNotSame($second, $this->cookieAppareil(), 'nouveau jeton pour cet appareil');

        $this->get('/espace')->assertOk();
        $this->sessionExpiree();
        $this->get('/espace')->assertOk();

        foreach ([$premier, $second] as $ancien) {
            $this->autreAppareil($ancien);
            $this->get('/espace')->assertRedirect(route('connexion'));
        }
    }

    public function test_double_verification_reinitialisee_ou_compte_desactive_appareils_oublies(): void
    {
        $appareils = app(AppareilService::class);
        $admin = $this->admin();
        $gestionnaire = $this->compteGestion();
        $autre = $this->compteGestion();
        [, $cookie] = $appareils->memoriser($gestionnaire);
        $appareils->memoriser($autre);

        app(AccesService::class)->reinitialiserTotp($gestionnaire, $admin);
        $this->assertSame(0, $gestionnaire->knownDevices()->count());
        $this->assertSame(1, $autre->knownDevices()->count(), 'les appareils des autres comptes ne bougent pas');

        // L'ancien cookie n'ouvre plus rien : pas d'accès à l'activation de la double vérification sans code PIN.
        $this->autreAppareil($cookie);
        $this->get('/double-verification')->assertRedirect(route('connexion'));

        $this->enGestion($admin);
        $this->post(route('gestion.parametres.comptes.actif', $autre))->assertSessionHasNoErrors();
        $this->assertFalse($autre->fresh()->is_active);
        $this->assertSame(0, $autre->knownDevices()->count());
    }

    public function test_appareil_oublie_apres_le_delai_sans_visite_chaque_visite_le_repousse(): void
    {
        $user = $this->adherentAvecPin();
        $this->connecter($user, '2580');

        // 90 jours par défaut : deux visites espacées de 80 jours gardent l'appareil.
        foreach ([80, 80] as $jours) {
            $this->travel($jours)->days();
            $this->sessionExpiree();
            $this->get('/espace')->assertOk();
        }

        $this->travel(91)->days();
        $this->sessionExpiree();
        $this->suivre($this->get('/espace'))->assertRedirect(route('connexion'));
        $this->assertNull($this->cookieAppareil());

        // La tâche quotidienne supprime les appareils dépassés.
        $this->assertSame(1, app(TachesQuotidiennes::class)->executer()['appareils_oublies']);
        $this->assertSame(0, KnownDevice::count());
    }

    public function test_le_delai_est_un_parametre_de_l_administrateur(): void
    {
        $user = $this->adherentAvecPin();
        $this->connecter($user, '2580');
        $cookie = $this->cookieAppareil();

        $this->autreAppareil();
        $this->enGestion($this->admin());
        $this->get('/gestion/parametres')->assertSee("Durée de mémorisation d'un appareil sans nouvelle visite")->assertSee('90 jours');
        $this->post('/gestion/parametres', ['key' => Parametre::DureeAppareilMemoriseJours->value, 'value' => '0', 'effective_from' => today()->toDateString()])
            ->assertSessionHasErrors('value');
        $this->post('/gestion/parametres', ['key' => Parametre::DureeAppareilMemoriseJours->value, 'value' => '30', 'effective_from' => today()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame(30, app(Parametres::class)->entier(Parametre::DureeAppareilMemoriseJours));

        $this->travel(31)->days();
        $this->autreAppareil($cookie);
        $this->get('/espace')->assertRedirect(route('connexion'));
    }

    public function test_code_provisoire_l_appareil_n_est_memorise_qu_apres_le_choix_du_code_pin(): void
    {
        $user = $this->adherentAvecPin();
        $code = app(AccesService::class)->genererCodeProvisoire($user, $this->gestionnaire());

        $this->connecter($user, $code)->assertRedirect(route('pin.changer'));
        $this->assertSame(0, KnownDevice::count());

        $this->suivre($this->post('/code-pin/changer', ['pin' => '8462', 'pin_confirmation' => '8462']))->assertRedirect(route('espace.accueil'));
        $this->assertSame(1, KnownDevice::count());

        $this->sessionExpiree();
        $this->get('/espace')->assertOk();
    }

    public function test_lien_code_pin_oublie_tous_les_appareils_oublies_la_session_du_lien_reste_ouverte(): void
    {
        $user = $this->adherentAvecPin();
        $user->forceFill(['email' => 'adherent@exemple.com'])->save();
        $this->connecter($user, '2580');
        $ancien = $this->cookieAppareil();

        $jeton = Str::random(48);
        PinResetToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $jeton), 'expires_at' => now()->addMinutes(30)]);
        $this->post("/code-pin/nouveau/{$jeton}", ['pin' => '8462', 'pin_confirmation' => '8462'])->assertRedirect(route('espace.accueil'));
        $this->assertSame(0, KnownDevice::count());
        $this->get('/espace')->assertOk();

        $this->autreAppareil($ancien);
        $this->get('/espace')->assertRedirect(route('connexion'));
    }

    public function test_un_blocage_pour_essais_errones_ne_ferme_pas_un_appareil_memorise(): void
    {
        $user = $this->adherentAvecPin();
        $this->connecter($user, '2580');
        $cookie = $this->cookieAppareil();

        // Quelqu'un d'autre essaie des codes depuis un autre appareil : l'accès par code PIN est bloqué.
        $this->autreAppareil();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/connexion', ['login' => $user->login, 'pin' => '9999']);
        }
        $this->assertTrue($user->fresh()->estBloque());

        $this->autreAppareil($cookie);
        $this->get('/espace')->assertOk();
    }

    public function test_la_restauration_d_une_sauvegarde_fait_oublier_les_appareils(): void
    {
        Storage::fake('local');
        $user = $this->adherentAvecPin();
        $nom = app(SauvegardeService::class)->sauvegarder();
        app(AppareilService::class)->memoriser($user);

        app(SauvegardeService::class)->restaurer($nom, true);
        $this->assertSame(0, KnownDevice::count());
    }
}
