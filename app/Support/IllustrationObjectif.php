<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Illustration d'un objectif du site public. Les objectifs sont saisis par l'administrateur
 * (« Titre | Texte ») : l'illustration se choisit d'après leurs mots, sans rien lui demander de plus.
 * Un objectif qui ne parle d'aucun des thèmes reçoit l'illustration neutre (une cible).
 */
class IllustrationObjectif
{
    /**
     * Thème (fichier public/img/objectifs/<thème>.svg) → couleur de la carte et débuts de mots, sans accent.
     * En cas d'égalité, le premier thème de la liste l'emporte.
     */
    private const THEMES = [
        'soutien' => ['rouge', ['deuil', 'endeuill', 'deces', 'decede', 'defunt', 'obseques', 'funerai', 'souten', 'soutien', 'appui', 'reconfort']],
        'solidarite' => ['bleu', ['solidar', 'entraid', 'ensemble', 'partag', 'repart', 'contribu', 'cotis', 'membre', 'fratern', 'union']],
        'developpement' => ['turquoise', ['developp', 'patrimoine', 'bati', 'constru', 'invest', 'projet', 'avenir', 'croissance', 'durable', 'epargn']],
    ];

    private const NEUTRE = ['nom' => 'cap', 'couleur' => 'orange'];

    /** @return array{nom: string, couleur: string} */
    public static function pour(string $titre, string $texte = ''): array
    {
        $titre = self::mots($titre);
        $texte = self::mots($texte);
        $choix = self::NEUTRE;
        $meilleur = 0;

        foreach (self::THEMES as $nom => [$couleur, $debuts]) {
            // Un mot du titre compte double : c'est lui qui dit de quoi parle l'objectif.
            $points = 2 * self::trouves($debuts, $titre) + self::trouves($debuts, $texte);
            if ($points > $meilleur) {
                $meilleur = $points;
                $choix = ['nom' => $nom, 'couleur' => $couleur];
            }
        }

        return $choix;
    }

    /** Texte en minuscules sans accent, précédé d'une espace : « bati » se cherche alors en début de mot. */
    private static function mots(string $texte): string
    {
        return ' '.preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($texte)));
    }

    private static function trouves(array $debuts, string $mots): int
    {
        return count(array_filter($debuts, fn (string $debut) => str_contains($mots, ' '.$debut)));
    }
}
