<?php

namespace App\Services;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\MotifRefus;
use App\Enums\StatutDemande;
use App\Models\Adherent;
use App\Models\MembershipRequest;
use App\Models\Person;
use App\Models\Phone;
use App\Models\User;
use App\Support\Journal;
use App\Support\References;
use App\Support\Telephone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * R11 — Demandes d'adhésion en ligne : nouvelle → à compléter (aller-retour) → validée ou refusée.
 * Une demande n'est pas une adhésion : seule la validation par un gestionnaire crée l'adhésion.
 */
class DemandeService
{
    public const MESSAGE_LIMITE = 'Vous avez déjà envoyé :n demandes aujourd\'hui avec ce numéro. Le gestionnaire vous rappellera.';

    public function __construct(private Parametres $parametres, private EmailService $emails) {}

    /** @param array $donnees données validées ; téléphones normalisés */
    public function creer(array $donnees, ?string $ip): MembershipRequest
    {
        $telephone = $donnees['adherent']['phone'];
        $max = $this->parametres->entier(Parametre::DemandesMaxParJour);
        $aujourdhui = CarbonImmutable::today();

        $dejaEnvoyees = MembershipRequest::where('phone', $telephone)
            ->whereBetween('created_at', [$aujourdhui->startOfDay(), $aujourdhui->endOfDay()])->count();
        if ($dejaEnvoyees >= $max) {
            throw ValidationException::withMessages(['adherent.phone' => str_replace(':n', (string) $max, self::MESSAGE_LIMITE)]);
        }

        $demande = DB::transaction(fn () => MembershipRequest::create([
            'reference' => References::demande($aujourdhui),
            'status' => StatutDemande::Nouvelle,
            'phone' => $telephone,
            'data' => $donnees,
            'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
        ]));

        if (! empty($donnees['adherent']['email'])) {
            $this->emails->mettreEnFile($donnees['adherent']['email'], "Votre demande d'adhésion {$demande->reference}",
                "Bonjour,\n\nNous avons bien reçu votre demande d'adhésion, référence {$demande->reference}.\n\n"
                ."Ce n'est pas encore une adhésion : un gestionnaire va vous appeler au ".Telephone::afficher($telephone)
                .", vérifier les informations et le frais initial, puis valider votre adhésion. Vous recevrez alors votre matricule, qui sert d'identifiant de connexion.",
                EmailService::PRIORITE_URGENT);
        }

        return $demande;
    }

    /**
     * Contrôle des doublons : même numéro (actuel ou ancien) chez un adhérent ou dans une autre
     * demande, ou même nom et date de naissance.
     *
     * @return list<string>
     */
    public function doublons(MembershipRequest $demande): array
    {
        $a = $demande->data['adherent'] ?? [];
        $numeros = array_filter([$demande->phone, $a['second_phone'] ?? null]);
        $alertes = [];

        foreach (Phone::with('adherent')->whereIn('number', $numeros)->get() as $tel) {
            $alertes[] = 'Le numéro '.Telephone::afficher($tel->number).' figure dans la fiche de '.$tel->adherent->nom_complet
                .' ('.$tel->adherent->matricule.')'.($tel->is_current ? '' : ', comme ancien numéro').'.';
        }
        foreach (MembershipRequest::where('id', '!=', $demande->id)->whereIn('phone', $numeros)->whereNotIn('status', [StatutDemande::Archivee->value])->get() as $autre) {
            $alertes[] = "Le même numéro a servi pour la demande {$autre->reference} ({$autre->status->libelle()}).";
        }
        if (! empty($a['birth_date'])) {
            $nom = mb_strtolower(trim(($a['last_name'] ?? '').' '.($a['first_names'] ?? '')));
            $memes = Person::with('adherent')->whereDate('birth_date', $a['birth_date'])->get()
                ->filter(fn (Person $p) => mb_strtolower($p->nom_complet) === $nom);
            foreach ($memes as $p) {
                $alertes[] = "Même nom et même date de naissance que {$p->nom_complet}, déclaré(e) chez {$p->adherent->matricule}.";
            }
        }

        return array_values(array_unique($alertes));
    }

    public function enregistrerVerifications(MembershipRequest $demande, array $cases, User $par): void
    {
        Journal::avec('demande.verifications', null, fn () => $demande->update([
            'checks' => array_merge($demande->checks ?? [], $cases, ['le' => now()->toDateTimeString(), 'par' => $par->name]),
        ]));
    }

    public function demanderComplement(MembershipRequest $demande, string $note, string $prevenu, User $par): void
    {
        $this->verifierATraiter($demande);
        Journal::avec('demande.a_completer', $note, function () use ($demande, $note, $prevenu, $par) {
            $demande->update([
                'status' => StatutDemande::ACompleter, 'missing_note' => $note, 'missing_notified_by' => $prevenu,
                'handled_by' => $par->id, 'handled_at' => now(),
            ]);
            Journal::enregistrer('demande.a_completer', $demande, null, ['reference' => $demande->reference], $note, $par);
        });

        $email = $demande->data['adherent']['email'] ?? null;
        if ($prevenu === 'email' && $email) {
            $this->emails->mettreEnFile($email, "Votre demande {$demande->reference} est à compléter",
                "Bonjour,\n\nPour traiter votre demande d'adhésion {$demande->reference}, il nous manque : {$note}.\n\nMerci de contacter le gestionnaire.",
                EmailService::PRIORITE_URGENT);
        }
    }

    public function refuser(MembershipRequest $demande, MotifRefus $motif, ?string $commentaire, User $par): void
    {
        $this->verifierATraiter($demande);
        Journal::avec('demande.refusee', $motif->libelle(), function () use ($demande, $motif, $commentaire, $par) {
            $demande->update([
                'status' => StatutDemande::Refusee, 'refusal_reason' => $motif, 'internal_comment' => $commentaire,
                'handled_by' => $par->id, 'handled_at' => now(),
            ]);
            Journal::enregistrer('demande.refusee', $demande, null, ['reference' => $demande->reference], $motif->libelle(), $par);
        });
    }

    /** P18 : demande nouvelle ou à compléter sans action depuis [30] jours → archivée. */
    public function archiverAnciennes(CarbonImmutable $aujourdhui): int
    {
        $jours = $this->parametres->entier(Parametre::DelaiArchivageDemandesJours, $aujourdhui);
        $anciennes = MembershipRequest::whereIn('status', [StatutDemande::Nouvelle->value, StatutDemande::ACompleter->value])
            ->where('updated_at', '<', $aujourdhui->subDays($jours)->startOfDay())->get();

        Journal::avec('demande.archivee', "Sans action depuis {$jours} jours", function () use ($anciennes) {
            $anciennes->each(fn (MembershipRequest $d) => $d->update(['status' => StatutDemande::Archivee]));
        });

        return $anciennes->count();
    }

    /** Données de la demande, au format de la fiche « Nouvelle adhésion ». */
    public function versFormulaire(MembershipRequest $demande): array
    {
        $d = $demande->data;
        $a = $d['adherent'] ?? [];

        return [
            'adherent' => [
                'last_name' => $a['last_name'] ?? '', 'first_names' => $a['first_names'] ?? '',
                'birth_date' => $a['birth_date'] ?? null, 'sex' => $a['sex'] ?? null,
                'phone' => isset($a['phone']) ? Telephone::afficher($a['phone']) : '', 'second_phone' => isset($a['second_phone']) ? Telephone::afficher($a['second_phone']) : '',
                'email' => $a['email'] ?? '', 'neighbourhood' => $a['neighbourhood'] ?? '',
            ],
            'famille_cochee' => count(array_filter($d['persons'] ?? [], fn ($p) => in_array($p['relation'] ?? '', ['conjoint', 'enfant'], true))) > 0,
            'famille' => array_values(array_filter($d['persons'] ?? [], fn ($p) => in_array($p['relation'] ?? '', ['conjoint', 'enfant'], true))),
            'autres' => array_values(array_filter($d['persons'] ?? [], fn ($p) => ($p['relation'] ?? '') === 'autre')),
            'beneficiary' => $d['beneficiary'] ?? [],
        ];
    }

    private function verifierATraiter(MembershipRequest $demande): void
    {
        if (! $demande->status->estATraiter()) {
            throw ValidationException::withMessages(['status' => 'Cette demande est déjà traitée ('.$demande->status->libelle().').']);
        }
    }
}
