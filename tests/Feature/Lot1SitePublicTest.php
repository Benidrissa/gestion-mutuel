<?php

namespace Tests\Feature;

use App\Models\EmailQueueItem;
use App\Models\MembershipRequest;
use App\Models\SiteContent;
use Tests\TestCase;

/** Lot 1 — Site public et demande d'adhésion en ligne. */
class Lot1SitePublicTest extends TestCase
{
    private function formulaire(array $surcharge = []): array
    {
        return array_replace_recursive([
            'adherent' => ['last_name' => 'Demandeur', 'first_names' => 'fictif 31', 'birth_date' => '1985-02-02', 'sex' => 'M',
                'phone' => '07 12 34 56 78', 'second_phone' => '', 'email' => '', 'neighbourhood' => '[Quartier]'],
            'famille_cochee' => '1',
            'famille' => [
                ['name' => 'Conjointe fictive', 'relation' => 'conjoint', 'birth_date' => '1988-04-12', 'sex' => 'F'],
                ['name' => 'Enfant fictif 1', 'relation' => 'enfant'], ['name' => 'Enfant fictif 2', 'relation' => 'enfant'],
                ['name' => 'Enfant fictif 3', 'relation' => 'enfant'], ['name' => '', 'relation' => 'enfant'],
            ],
            'autres' => [['name' => 'Personne fictive A', 'relation_detail' => 'Mère'], ['name' => '']],
            'beneficiary' => ['name' => 'Personne fictive B', 'relation' => 'frère', 'phone' => ''],
            'robot' => '7',
        ], $surcharge);
    }

    public function test_accueil_parametres_en_vigueur_et_chiffres_cles_calcules(): void
    {
        $this->adherentActif('2025-01-10');

        $this->get('/')->assertOk()
            ->assertSee("5\u{00A0}000\u{00A0}F", false)
            ->assertSee("500\u{00A0}000\u{00A0}F", false)
            ->assertSee('carence de 2 mois', false)
            ->assertSee('Nos actions en chiffres')
            ->assertDontSee('Adhérent fictif', false); // aucune donnée d'adhérent sur le site public
    }

    public function test_logo_slogan_et_chiffres_cles_illustres(): void
    {
        $page = $this->get('/')->assertOk()
            ->assertSee('img/logo.png', false)
            ->assertSee('img/logo-petit.png', false)
            ->assertSee('favicon.ico', false)
            ->assertSee('Ensemble, allons plus loin.');

        // Chaque chiffre clé a son icône et sa couleur.
        $this->assertSame(4, preg_match_all('/class="stat stat--icone stat--\w+">\s*<span class="ico"><svg/', $page->getContent()));
        foreach (['bleu', 'turquoise', 'rouge', 'orange'] as $couleur) {
            $page->assertSee('class="stat stat--icone stat--'.$couleur.'"', false);
        }

        foreach (['img/logo.png', 'img/logo-petit.png', 'img/icone-180.png', 'favicon.ico'] as $fichier) {
            $this->assertGreaterThan(0, filesize(public_path($fichier)), $fichier);
        }
    }

    public function test_chaque_coordonnee_a_son_icone_et_sa_couleur(): void
    {
        $page = $this->get('/')->assertOk();

        $this->assertSame(4, preg_match_all('/class="card card--serre coord coord--\w+">\s*<span class="coord-tete"><span class="ico"><svg/', $page->getContent()));
        foreach (['Adresse' => 'bleu', 'Téléphone' => 'turquoise', 'E-mail' => 'rouge', 'Permanence' => 'orange'] as $libelle => $couleur) {
            $this->assertMatchesRegularExpression(
                '/coord coord--'.$couleur.'">\s*<span class="coord-tete"><span class="ico"><svg.*?<\/svg><\/span><span class="lib">'.$libelle.'<\/span>/s',
                $page->getContent(),
            );
        }
    }

    public function test_chaque_objectif_a_son_illustration(): void
    {
        $carte = fn (string $couleur, string $fichier, string $titre) => '/class="card card--serre objectif objectif--'.$couleur.'">\s*'
            .'<span class="objectif-illu"><img src="[^"]*\/img\/objectifs\/'.$fichier.'\.svg\?v=\d+" width="240" height="140" alt="" [^>]*><\/span>\s*'
            .'<h3>'.preg_quote($titre, '/').'<\/h3>/';

        // Textes de départ : le deuil, la solidarité, le développement.
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'class="objectif-illu"'));
        $this->assertMatchesRegularExpression($carte('rouge', 'soutien', 'Soutenir dans le deuil'), $html);
        $this->assertMatchesRegularExpression($carte('bleu', 'solidarite', 'Vivre la solidarité'), $html);
        $this->assertMatchesRegularExpression($carte('turquoise', 'developpement', 'Agir pour le développement'), $html);

        // L'administrateur réécrit les objectifs : l'illustration suit les mots, la cible va à l'objectif hors thème.
        SiteContent::where('key', 'objectifs')->update(['body' => "Bâtir un patrimoine commun | Pour demain.\nFormer les jeunes"]);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'class="objectif-illu"'));
        $this->assertMatchesRegularExpression($carte('turquoise', 'developpement', 'Bâtir un patrimoine commun'), $html);
        $this->assertMatchesRegularExpression($carte('orange', 'cap', 'Former les jeunes'), $html);

        // Les quatre dessins sont servis par le site : des images simples, sans script ni style (CSP).
        foreach (['soutien', 'solidarite', 'developpement', 'cap'] as $fichier) {
            $svg = file_get_contents(public_path('img/objectifs/'.$fichier.'.svg'));
            $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="240" height="140" viewBox="0 0 240 140">', $svg, $fichier);
            $this->assertDoesNotMatchRegularExpression('/<script|<style|style=|href=/', $svg, $fichier);
        }
    }

    public function test_une_longue_adresse_e_mail_peut_passer_a_la_ligne_dans_le_contact(): void
    {
        SiteContent::where('key', 'contact_email')->update(['body' => 'une-tres-longue-adresse-fictive@exemple.com <b>']);

        $this->get('/')->assertOk()
            ->assertSee('une-tres-longue-adresse-fictive<wbr>@exemple.com &lt;b&gt;', false);
    }

    public function test_le_projecteur_de_l_accueil_est_signale_au_script(): void
    {
        // Sans JavaScript, le rond de lumière passe une seule fois (app.css). app.js ([data-projecteur]) le fait
        // continuer tant que la zone des textes est à l'écran et l'arrête quand elle en sort.
        $this->get('/')->assertOk()
            ->assertSee('<section class="hero" data-projecteur>', false)
            ->assertSee('<div class="hero-text">', false);
    }

    public function test_notre_histoire_liste_entiere_et_frise_animee_en_reserve(): void
    {
        SiteContent::where('key', 'histoire')->update(['body' => "2021 | Démarrage | Cinq adhérents fictifs.\n2024 | Déclaration <officielle> | Dossier déposé.\n2026 | Site en ligne\n2027"]);

        $page = $this->get('/')->assertOk()
            ->assertSeeInOrder(['<h3>Démarrage</h3>', '<h3>Déclaration &lt;officielle&gt;</h3>', '<h3>Site en ligne</h3>'], false);
        $html = $page->getContent();

        // Sans JavaScript, la liste des étapes est entière ; le rail et les commandes de l'animation
        // (un point par étape, précédent, lecture, suivant) attendent masqués que app.js les montre.
        $this->assertSame(4, substr_count($html, '<span class="annee">'));
        $this->assertSame(4, substr_count($html, 'data-frise-arret'));
        $page->assertSee('<div class="frise-rail" data-frise-rail hidden>', false)
            ->assertSee('<div class="frise-commandes" data-frise-commandes hidden>', false)
            ->assertSee('<span class="frise-date">2024</span><span class="sr-only"> : Déclaration &lt;officielle&gt;</span>', false)
            ->assertSee('<span class="frise-date">2027</span><span class="frise-point">', false) // étape sans titre : la date seule
            ->assertSee('aria-label="Étape précédente"', false)
            ->assertSee('aria-label="Étape suivante"', false);
    }

    public function test_demande_envoyee_avec_reference(): void
    {
        $this->get('/adhesion')->assertOk()->assertSee('Question anti-robot');

        $reponse = $this->withSession(['robot_reponse' => 7])->post('/adhesion', $this->formulaire());

        $demande = MembershipRequest::firstOrFail();
        $reponse->assertRedirect(route('adhesion.envoyee'));
        $this->assertSame('+2250712345678', $demande->phone);
        $this->assertSame(6, $demande->positions);
        $this->assertCount(5, $demande->data['persons']);
        $this->followRedirects($reponse)->assertSee($demande->reference)->assertSee('07 •• •• 56 78');
    }

    public function test_estimation_du_cas_a_15000(): void
    {
        // Mauvaise réponse anti-robot : le formulaire revient avec la saisie et l'estimation recalculée.
        $this->withSession(['robot_reponse' => 9])->from('/adhesion')->post('/adhesion', $this->formulaire())->assertRedirect('/adhesion');

        $this->get('/adhesion')->assertSee("15\u{00A0}000\u{00A0}F", false)->assertSee('Réponse incorrecte à la question anti-robot');
        $this->assertSame(0, MembershipRequest::count());
    }

    public function test_cas_p_quatrieme_demande_le_meme_jour(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->withSession(['robot_reponse' => 7])->post('/adhesion', $this->formulaire())->assertRedirect(route('adhesion.envoyee'));
        }

        $this->withSession(['robot_reponse' => 7])->from('/adhesion')->post('/adhesion', $this->formulaire())->assertRedirect('/adhesion');
        $this->get('/adhesion')->assertSee("Vous avez déjà envoyé 3 demandes aujourd'hui avec ce numéro. Le gestionnaire vous rappellera.");
        $this->assertSame(3, MembershipRequest::count());
    }

    public function test_champ_piege_et_telephone_invalide(): void
    {
        $this->withSession(['robot_reponse' => 7])->post('/adhesion', $this->formulaire(['site_web' => 'http://spam']))->assertSessionHasErrors('site_web');
        $this->withSession(['robot_reponse' => 7])->post('/adhesion', $this->formulaire(['adherent' => ['phone' => '12']]))->assertSessionHasErrors('adherent.phone');
        $this->assertSame(0, MembershipRequest::count());
    }

    public function test_accuse_de_reception_par_e_mail_si_adresse(): void
    {
        $this->withSession(['robot_reponse' => 7])->post('/adhesion', $this->formulaire(['adherent' => ['email' => 'Demandeur@Exemple.com']]));

        $this->assertSame(1, EmailQueueItem::where('to_address', 'demandeur@exemple.com')->count());
    }

    public function test_en_tetes_de_securite(): void
    {
        $this->get('/')->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    }
}
