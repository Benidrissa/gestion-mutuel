<?php

namespace Tests\Unit\Support;

use App\Support\IllustrationObjectif;
use PHPUnit\Framework\TestCase;

/** Accueil public : l'illustration d'un objectif se choisit d'après les mots saisis par l'administrateur. */
class IllustrationObjectifTest extends TestCase
{
    public function test_les_trois_objectifs_de_la_mutuelle_ont_chacun_leur_illustration(): void
    {
        $this->assertSame(
            ['nom' => 'soutien', 'couleur' => 'rouge'],
            IllustrationObjectif::pour('Nous soutenir mutuellement face au deuil', "Verser un appui financier à l'adhérent principal qui perd une personne déclarée, ou à son ayant droit s'il décède."),
        );
        $this->assertSame(
            ['nom' => 'solidarite', 'couleur' => 'bleu'],
            IllustrationObjectif::pour('Vivre la solidarité', "Répartir l'effort entre tous les membres : chacun contribue selon le nombre de personnes qu'il a déclarées."),
        );
        $this->assertSame(
            ['nom' => 'developpement', 'couleur' => 'turquoise'],
            IllustrationObjectif::pour('Agir pour le développement', 'Batir un Patrimoine commun, solide et durable.'),
        );
    }

    public function test_accents_et_majuscules_ne_comptent_pas(): void
    {
        $this->assertSame('soutien', IllustrationObjectif::pour('FACE AU DÉCÈS')['nom']);
        $this->assertSame('developpement', IllustrationObjectif::pour('Bâtir ensemble notre PATRIMOINE')['nom']);
    }

    public function test_sans_mot_reconnu_dans_le_titre_le_texte_decide(): void
    {
        $this->assertSame('solidarite', IllustrationObjectif::pour('Notre deuxième objectif', "L'entraide entre les familles.")['nom']);
    }

    public function test_le_titre_pese_plus_que_le_texte(): void
    {
        // Un mot du titre (développement) contre un mot du texte (deuil).
        $this->assertSame('developpement', IllustrationObjectif::pour('Agir pour le développement', 'Y compris dans le deuil.')['nom']);
    }

    public function test_un_mot_ne_se_reconnait_qu_a_son_debut(): void
    {
        // « combatif » contient « bati », sans parler de bâtir.
        $this->assertSame('cap', IllustrationObjectif::pour('Rester combatif')['nom']);
    }

    public function test_un_objectif_hors_theme_recoit_l_illustration_neutre(): void
    {
        $this->assertSame(['nom' => 'cap', 'couleur' => 'orange'], IllustrationObjectif::pour('Former les jeunes', '[Texte à préciser.]'));
        $this->assertSame(['nom' => 'cap', 'couleur' => 'orange'], IllustrationObjectif::pour(''));
    }
}
