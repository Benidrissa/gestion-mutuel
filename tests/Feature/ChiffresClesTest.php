<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\KeyFigure;
use Tests\TestCase;

/**
 * Chiffres clés du site public : calculés à partir de la base, ou saisis par l'administrateur,
 * chiffre par chiffre, avec retour possible au calcul automatique.
 */
class ChiffresClesTest extends TestCase
{
    private const TOUT_AUTO = [
        'mode_personnes' => 'auto', 'valeur_personnes' => '',
        'mode_adherents' => 'auto', 'valeur_adherents' => '',
        'mode_cas_assistes' => 'auto', 'valeur_cas_assistes' => '',
        'mode_montant_decaisse' => 'auto', 'valeur_montant_decaisse' => '',
    ];

    public function test_par_defaut_les_chiffres_sont_calcules(): void
    {
        $this->adherentActif('2025-01-10', 3, false, []); // 1 adhérent, 4 personnes

        $this->get('/')->assertOk()
            ->assertSee('Calculés automatiquement à partir de la base de données.')
            ->assertViewHas('chiffres', fn ($c) => $c['saisis'] === []
                && $c['valeurs'] === ['personnes' => 4, 'adherents' => 1, 'cas_assistes' => 0, 'montant_decaisse' => 0]);
    }

    public function test_l_administrateur_saisit_des_valeurs_puis_revient_au_calcul(): void
    {
        $this->adherentActif('2025-01-10', 3, false, []);
        $admin = $this->enGestion($this->admin());

        $this->get(route('gestion.parametres.index'))->assertOk()
            ->assertSee('Nos actions en chiffres')
            ->assertSee('Calcul automatique : 4');

        $this->post(route('gestion.parametres.chiffres'), [
            'mode_personnes' => 'saisie', 'valeur_personnes' => '150',
            'mode_montant_decaisse' => 'saisie', 'valeur_montant_decaisse' => "2 500\u{00A0}000",
            // « Valeur saisie » remplie mais calcul automatique choisi : la valeur est ignorée.
            'mode_adherents' => 'auto', 'valeur_adherents' => '99',
            'mode_cas_assistes' => 'auto', 'valeur_cas_assistes' => '',
        ])->assertSessionHasNoErrors()->assertSessionHas('ok', 'Chiffres clés du site public mis à jour.');

        $this->get('/')->assertSee('Tenus à jour par la mutuelle.')
            ->assertSee("2\u{00A0}500\u{00A0}000\u{00A0}F", false)
            ->assertViewHas('chiffres', fn ($c) => $c['saisis'] === ['personnes', 'montant_decaisse']
                && $c['valeurs'] === ['personnes' => 150, 'adherents' => 1, 'cas_assistes' => 0, 'montant_decaisse' => 2500000]);

        $ligne = AuditLog::where('action', 'chiffres.modifies')->sole();
        $this->assertSame($admin->id, $ligne->user_id);
        $this->assertSame(['Personnes déclarées' => 'calcul automatique', 'Montant total décaissé' => 'calcul automatique'], $ligne->old_values);
        $this->assertSame(['Personnes déclarées' => 150, 'Montant total décaissé' => 2500000], $ligne->new_values);
        $this->assertDatabaseHas('audit_log', ['action' => 'key_figure.created', 'user_id' => $admin->id]);

        // Retour au calcul automatique.
        $this->post(route('gestion.parametres.chiffres'), self::TOUT_AUTO)->assertSessionHasNoErrors();
        $this->assertSame(0, KeyFigure::whereNotNull('manual_value')->count());
        $this->get('/')->assertSee('Calculés automatiquement à partir de la base de données.')
            ->assertViewHas('chiffres', fn ($c) => $c['valeurs']['personnes'] === 4 && $c['valeurs']['montant_decaisse'] === 0);
        $this->assertSame(2, AuditLog::where('action', 'chiffres.modifies')->count());
    }

    public function test_sans_changement_rien_n_est_journalise(): void
    {
        $this->enGestion($this->admin());

        $this->post(route('gestion.parametres.chiffres'), self::TOUT_AUTO)->assertSessionHas('ok', 'Chiffres clés : aucun changement.');
        $this->assertSame(0, AuditLog::where('action', 'chiffres.modifies')->count());
        $this->assertSame(0, KeyFigure::count());
    }

    public function test_valeur_saisie_manquante_ou_invalide(): void
    {
        $this->enGestion($this->admin());

        $this->post(route('gestion.parametres.chiffres'), ['mode_personnes' => 'saisie', 'valeur_personnes' => ''] + self::TOUT_AUTO)
            ->assertSessionHasErrors(['valeur_personnes' => 'Saisissez la valeur à afficher, ou choisissez le calcul automatique.']);
        $this->post(route('gestion.parametres.chiffres'), ['mode_personnes' => 'saisie', 'valeur_personnes' => '12,5'] + self::TOUT_AUTO)
            ->assertSessionHasErrors('valeur_personnes');
        $this->post(route('gestion.parametres.chiffres'), ['mode_adherents' => 'saisie', 'valeur_adherents' => '-3'] + self::TOUT_AUTO)
            ->assertSessionHasErrors('valeur_adherents');
        $this->post(route('gestion.parametres.chiffres'), ['mode_cas_assistes' => 'autre'] + self::TOUT_AUTO)
            ->assertSessionHasErrors('mode_cas_assistes');
        $this->assertSame(0, KeyFigure::count());

        // Calcul automatique choisi : le champ mal rempli est ignoré.
        $this->post(route('gestion.parametres.chiffres'), ['valeur_personnes' => '12,5', 'valeur_adherents' => '-3'] + self::TOUT_AUTO)
            ->assertSessionHasNoErrors()->assertSessionHas('ok', 'Chiffres clés : aucun changement.');
        $this->assertSame(0, KeyFigure::count());
    }

    public function test_reserve_a_l_administrateur(): void
    {
        $saisie = ['mode_personnes' => 'saisie', 'valeur_personnes' => '150'] + self::TOUT_AUTO;

        $this->enGestion();
        $this->post(route('gestion.parametres.chiffres'), $saisie)->assertForbidden();
        $this->enGestion($this->compteGestion(Role::Consultation));
        $this->post(route('gestion.parametres.chiffres'), $saisie)->assertForbidden();

        $this->assertSame(0, KeyFigure::count());
    }
}
