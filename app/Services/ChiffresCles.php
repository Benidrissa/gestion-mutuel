<?php

namespace App\Services;

use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Models\Adherent;
use App\Models\Death;
use App\Models\KeyFigure;
use App\Models\Person;
use App\Models\User;
use App\Support\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Chiffres clés publics (docs/04, 4.3). Par défaut calculés à partir de la base : adhérents
 * principaux non partis ni décédés, personnes déclarées actives, décès avec appui versé, total
 * des appuis versés. Pour chaque chiffre, l'administrateur peut afficher une valeur saisie à la
 * place du calcul (par exemple pour compter les années d'avant le site), puis revenir au calcul.
 */
class ChiffresCles
{
    /** Les chiffres, dans l'ordre du site public. */
    public const LIBELLES = [
        'personnes' => 'Personnes déclarées',
        'adherents' => 'Adhérents principaux',
        'cas_assistes' => 'Cas de deuil assistés',
        'montant_decaisse' => 'Montant total décaissé',
    ];

    /** @return array{personnes: int, adherents: int, cas_assistes: int, montant_decaisse: int} */
    public function calculer(): array
    {
        $membres = Adherent::whereNotIn('status', [StatutAdherent::Parti->value, StatutAdherent::Decede->value]);

        return [
            'personnes' => Person::where('status', StatutPersonne::Active->value)->whereIn('adherent_id', (clone $membres)->select('id'))->count(),
            'adherents' => (clone $membres)->count(),
            'cas_assistes' => Death::whereNotNull('paid_on')->count(),
            'montant_decaisse' => (int) Death::whereNotNull('paid_on')->sum('support_amount'),
        ];
    }

    /** Valeurs saisies par l'administrateur ; un chiffre absent se calcule. @return array<string, int> */
    public function saisies(): array
    {
        $lues = KeyFigure::whereNotNull('manual_value')->pluck('manual_value', 'key');
        $saisies = [];
        foreach (array_keys(self::LIBELLES) as $cle) {
            if (isset($lues[$cle])) {
                $saisies[$cle] = (int) $lues[$cle];
            }
        }

        return $saisies;
    }

    /**
     * Chiffres du site public : la valeur saisie quand il y en a une, sinon le calcul.
     *
     * @return array{valeurs: array{personnes: int, adherents: int, cas_assistes: int, montant_decaisse: int}, saisis: list<string>}
     */
    public function afficher(): array
    {
        $saisies = $this->saisies();

        return ['valeurs' => array_replace($this->calculer(), $saisies), 'saisis' => array_keys($saisies)];
    }

    public static function formater(string $cle, int $valeur): string
    {
        return $cle === 'montant_decaisse' ? fcfa($valeur) : nombre($valeur);
    }

    /**
     * Choix de l'administrateur pour chaque chiffre : un entier à afficher, ou null pour le calcul
     * automatique. Seuls les chiffres qui changent sont écrits, et le changement passe au journal.
     *
     * @param  array<string, ?int>  $choix
     * @return int nombre de chiffres changés
     */
    public function enregistrer(array $choix, User $par): int
    {
        $avant = $this->saisies();
        $changes = array_values(array_filter(
            array_keys(self::LIBELLES),
            fn (string $cle) => array_key_exists($cle, $choix) && ($avant[$cle] ?? null) !== $choix[$cle],
        ));
        if ($changes === []) {
            return 0;
        }

        $decrire = fn (array $valeurs) => array_combine(
            array_map(fn ($cle) => self::LIBELLES[$cle], $changes),
            array_map(fn ($cle) => $valeurs[$cle] ?? 'calcul automatique', $changes),
        );

        DB::transaction(function () use ($changes, $choix, $avant, $par, $decrire) {
            Journal::avec('chiffres.modifies', null, function () use ($changes, $choix, $par) {
                foreach ($changes as $cle) {
                    KeyFigure::updateOrCreate(['key' => $cle], ['manual_value' => $choix[$cle], 'updated_by' => $par->id]);
                }
            });
            Journal::enregistrer('chiffres.modifies', null, $decrire($avant), $decrire($choix), null, $par);
        });

        return count($changes);
    }
}
