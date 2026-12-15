<?php

namespace App\Http\Requests;

use App\Models\Adherent;
use Illuminate\Foundation\Http\FormRequest;

class NouvelleAdhesionRequest extends FormRequest
{
    use ReglesAdhesion;

    public function authorize(): bool
    {
        return $this->user()->can('create', Adherent::class);
    }

    /** « 15 000 » ou « 15.000 » : on garde les chiffres. */
    protected function prepareForValidation(): void
    {
        $montant = $this->input('paiement.amount');
        if (is_string($montant) && $montant !== '') {
            $this->merge(['paiement' => array_merge((array) $this->input('paiement'), ['amount' => preg_replace('/\D/', '', $montant)])]);
        }
    }

    public function rules(): array
    {
        return $this->reglesAdhesion() + [
            'adherent.joined_on' => ['required', 'date', 'before_or_equal:today'],
            'adherent.second_phone_owner' => ['nullable', 'string', 'max:100'],
            'adherent.matricule' => ['nullable', 'regex:/^MCSD-\d{4,}$/', 'unique:adherents,matricule'],
            'paiement.amount' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'paiement.method' => ['nullable', 'in:especes,mobile_money,virement'],
            'acces.activation' => ['nullable', 'boolean'],
            'acces.provisoire' => ['nullable', 'boolean'],
            'demande_id' => ['nullable', 'integer', 'exists:membership_requests,id'],
            'ignorer_doublon_telephone' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return $this->messagesAdhesion() + [
            'adherent.matricule.regex' => 'Le matricule repris doit avoir la forme MCSD-0042.',
            'adherent.matricule.unique' => 'Ce matricule est déjà attribué.',
            'adherent.joined_on.before_or_equal' => "La date d'adhésion ne peut pas être dans le futur.",
            'paiement.amount.integer' => 'Le montant reçu est un nombre entier de francs, sans virgule ni espace.',
        ];
    }

    public function attributes(): array
    {
        return $this->attributsAdhesion() + ['paiement.amount' => 'montant reçu', 'adherent.matricule' => 'matricule'];
    }

    public function donnees(): array
    {
        $v = $this->validated();
        $d = $this->donneesAdhesion();
        $d['adherent']['joined_on'] = $v['adherent']['joined_on'];
        $d['adherent']['matricule'] = $v['adherent']['matricule'] ?? null;
        $d['paiement'] = ['amount' => (int) ($v['paiement']['amount'] ?? 0), 'method' => $v['paiement']['method'] ?? 'especes'];
        $d['acces'] = ['activation' => (bool) ($v['acces']['activation'] ?? false), 'provisoire' => (bool) ($v['acces']['provisoire'] ?? false)];
        $d['ignorer_doublon_telephone'] = (bool) ($v['ignorer_doublon_telephone'] ?? false);

        return $d;
    }
}
