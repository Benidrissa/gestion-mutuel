<?php

namespace App\Http\Requests;

use App\Support\Telephone;
use Closure;

/**
 * Règles communes à la demande en ligne et à la fiche « Nouvelle adhésion ».
 * Téléphone obligatoire, e-mail facultatif ; les lignes de personnes laissées vides sont ignorées.
 */
trait ReglesAdhesion
{
    public static function regleTelephone(): Closure
    {
        return function (string $attribut, mixed $valeur, Closure $echec) {
            if (filled($valeur) && Telephone::normaliser((string) $valeur) === null) {
                $echec('Numéro de téléphone non valable. Exemple : 07 00 00 00 00.');
            }
        };
    }

    protected function reglesAdhesion(): array
    {
        return [
            'adherent.last_name' => ['required', 'string', 'max:100'],
            'adherent.first_names' => ['required', 'string', 'max:150'],
            'adherent.birth_date' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'adherent.sex' => ['required', 'in:F,M'],
            'adherent.phone' => ['required', 'string', 'max:25', self::regleTelephone()],
            'adherent.second_phone' => ['nullable', 'string', 'max:25', self::regleTelephone()],
            'adherent.email' => ['nullable', 'email:rfc', 'max:150'],
            'adherent.neighbourhood' => ['required', 'string', 'max:150'],
            'famille_cochee' => ['nullable', 'boolean'],
            'famille' => ['nullable', 'array', 'max:15'],
            'famille.*.name' => ['nullable', 'string', 'max:150'],
            'famille.*.relation' => ['nullable', 'in:conjoint,enfant'],
            'famille.*.birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'famille.*.sex' => ['nullable', 'in:F,M'],
            'autres' => ['nullable', 'array', 'max:10'],
            'autres.*.name' => ['nullable', 'string', 'max:150'],
            'autres.*.relation_detail' => ['nullable', 'required_with:autres.*.name', 'string', 'max:60'],
            'autres.*.birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'beneficiary.name' => ['required', 'string', 'max:150'],
            'beneficiary.relation' => ['required', 'string', 'max:60'],
            'beneficiary.phone' => ['nullable', 'string', 'max:25', self::regleTelephone()],
        ];
    }

    protected function messagesAdhesion(): array
    {
        return [
            'autres.*.relation_detail.required_with' => 'Indiquez le lien de chaque autre personne déclarée (ex. mère, frère).',
            'adherent.birth_date.before_or_equal' => 'La date de naissance ne peut pas être dans le futur.',
            'famille.*.birth_date.before_or_equal' => "Une date de naissance d'un membre de la famille est dans le futur.",
        ];
    }

    protected function attributsAdhesion(): array
    {
        return [
            'adherent.last_name' => 'nom', 'adherent.first_names' => 'prénoms', 'adherent.birth_date' => 'date de naissance',
            'adherent.sex' => 'sexe', 'adherent.phone' => 'téléphone principal', 'adherent.second_phone' => 'second numéro',
            'adherent.email' => 'e-mail', 'adherent.neighbourhood' => 'quartier ou adresse', 'adherent.joined_on' => "date d'adhésion",
            'beneficiary.name' => "nom de l'ayant droit", 'beneficiary.relation' => "lien de l'ayant droit",
            'beneficiary.phone' => "téléphone de l'ayant droit", 'famille.*.name' => 'nom', 'autres.*.name' => 'nom',
        ];
    }

    /** Données nettoyées : téléphones normalisés, lignes vides retirées. */
    public function donneesAdhesion(): array
    {
        $v = $this->validated();
        $a = $v['adherent'];
        $familleCochee = (bool) ($v['famille_cochee'] ?? false);

        return [
            'adherent' => [
                'last_name' => trim($a['last_name']),
                'first_names' => trim($a['first_names']),
                'birth_date' => $a['birth_date'] ?? null,
                'sex' => $a['sex'] ?? null,
                'phone' => Telephone::normaliser($a['phone']),
                'second_phone' => Telephone::normaliser($a['second_phone'] ?? null),
                'second_phone_owner' => $a['second_phone_owner'] ?? null,
                'email' => filled($a['email'] ?? null) ? mb_strtolower(trim($a['email'])) : null,
                'neighbourhood' => $a['neighbourhood'] ?? null,
            ],
            'famille' => $familleCochee ? array_values(array_map(fn ($p) => [
                'name' => trim($p['name']), 'relation' => $p['relation'] ?? 'enfant',
                'birth_date' => $p['birth_date'] ?? null, 'sex' => $p['sex'] ?? null,
            ], array_filter($v['famille'] ?? [], fn ($p) => filled($p['name'] ?? null)))) : [],
            'autres' => array_values(array_map(fn ($p) => [
                'name' => trim($p['name']), 'relation_detail' => trim($p['relation_detail'] ?? ''),
                'birth_date' => $p['birth_date'] ?? null, 'sex' => $p['sex'] ?? null,
            ], array_filter($v['autres'] ?? [], fn ($p) => filled($p['name'] ?? null)))),
            'beneficiary' => [
                'name' => trim($v['beneficiary']['name']), 'relation' => trim($v['beneficiary']['relation']),
                'phone' => Telephone::normaliser($v['beneficiary']['phone'] ?? null),
            ],
        ];
    }
}
