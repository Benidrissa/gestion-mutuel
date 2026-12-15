<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DemandeAdhesionRequest extends FormRequest
{
    use ReglesAdhesion;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->reglesAdhesion() + [
            'robot' => ['required', 'integer', function ($attribut, $valeur, $echec) {
                if ((int) $valeur !== (int) session('robot_reponse', -1)) {
                    $echec('Réponse incorrecte à la question anti-robot. Faites le calcul et réessayez.');
                }
            }],
            'site_web' => ['prohibited'], // champ piège invisible : un humain le laisse vide
        ];
    }

    public function messages(): array
    {
        return $this->messagesAdhesion() + [
            'robot.required' => 'Répondez à la question anti-robot.',
            'robot.integer' => 'Répondez à la question anti-robot avec un nombre.',
            'site_web.prohibited' => 'La demande n\'a pas pu être envoyée. Réessayez.',
        ];
    }

    public function attributes(): array
    {
        return $this->attributsAdhesion();
    }

    /** Données de la demande, au format enregistré dans membership_requests.data. */
    public function donneesDemande(): array
    {
        $d = $this->donneesAdhesion();

        return [
            'adherent' => array_diff_key($d['adherent'], ['second_phone_owner' => 1]),
            'persons' => [
                ...$d['famille'],
                ...array_map(fn ($p) => $p + ['relation' => 'autre'], $d['autres']),
            ],
            'beneficiary' => $d['beneficiary'],
        ];
    }
}
