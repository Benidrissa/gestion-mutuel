<?php

namespace Tests\Unit\Domain;

use App\Models\AuditLog;
use App\Services\AdhesionService;
use App\Services\AccesService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Journal : toute saisie d'un compte de gestion, avec l'avant et l'après ; jamais de secret. */
class JournalTest extends TestCase
{
    public function test_modification_par_un_compte_de_gestion_avec_avant_et_apres(): void
    {
        $a = $this->adhesion('2025-01-10');
        $gestionnaire = $this->compteGestion();
        $this->actingAs($gestionnaire);

        app(AdhesionService::class)->modifierIdentite($a, ['last_name' => 'Nouveau nom', 'first_names' => $a->first_names, 'birth_date' => '1980-03-14', 'sex' => 'M', 'neighbourhood' => 'Autre quartier'], $gestionnaire);

        $ligne = AuditLog::where('action', 'adherent.updated')->where('subject_id', $a->id)->latest('id')->firstOrFail();
        $this->assertSame($gestionnaire->id, $ligne->user_id);
        $this->assertSame('Adhérent', $ligne->old_values['last_name']);
        $this->assertSame('Nouveau nom', $ligne->new_values['last_name']);
        $this->assertArrayNotHasKey('updated_at', $ligne->new_values);
    }

    public function test_aucun_code_pin_ni_secret_au_journal_ni_en_clair_en_base(): void
    {
        $a = $this->adhesion('2025-01-10', email: 'adherent@exemple.com');
        $admin = $this->admin();
        $this->actingAs($admin);
        $acces = app(AccesService::class);
        $user = $a->user;

        $acces->definirPin($user, '2580', 'test');
        $code = $acces->genererCodeProvisoire($user, $admin);
        $acces->activerTotp($admin2 = $this->compteGestion(totp: false), $secret = $acces->nouveauSecret(), (new \PragmaRX\Google2FA\Google2FA)->getCurrentOtp($secret));

        $tout = json_encode(DB::table('audit_log')->get()).json_encode(DB::table('users')->get());
        $this->assertStringNotContainsString('"2580"', $tout);
        $this->assertStringNotContainsString($code, json_encode(DB::table('audit_log')->get()));
        $this->assertStringNotContainsString($secret, $tout, 'le secret TOTP est chiffré');
        $this->assertNotSame('2580', DB::table('users')->where('id', $user->id)->value('pin_hash'));
    }

    public function test_les_visiteurs_et_adherents_ne_creent_pas_de_lignes_automatiques(): void
    {
        $this->adhesion('2025-01-10');

        $this->assertSame(0, AuditLog::where('action', 'like', '%.created')->whereNotNull('user_id')->count());
    }
}
