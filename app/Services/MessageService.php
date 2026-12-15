<?php

namespace App\Services;

use App\Domain\Messages\Gabarit;
use App\Enums\Audience;
use App\Enums\Canal;
use App\Enums\StatutAdherent;
use App\Enums\StatutEmail;
use App\Enums\TypeMessageAuto;
use App\Models\Adherent;
use App\Models\AutomaticMessageSetting;
use App\Models\Call;
use App\Models\CallLine;
use App\Models\Message;
use App\Models\MessageRecipient;
use App\Models\User;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Messages personnels : rédigés par un compte de gestion ou automatiques. Chaque adhérent les
 * lit dans son espace ; ceux qui ont un e-mail les reçoivent aussi par e-mail (file d'envoi).
 */
class MessageService
{
    public function __construct(private CompteService $comptes, private AppelService $appels, private EmailService $emails) {}

    /** Destinataires d'une audience. */
    public function destinataires(Audience $audience, ?int $adherentId = null): Collection
    {
        return match ($audience) {
            Audience::UnAdherent => Adherent::whereKey($adherentId)->get(),
            Audience::Actifs => Adherent::where('status', StatutAdherent::Actif->value)->orderBy('matricule')->get(),
            Audience::EnCarence => Adherent::where('status', StatutAdherent::EnCarence->value)->orderBy('matricule')->get(),
            Audience::EnRetard => Adherent::whereIn('id', $this->comptes->arrieresParAdherent()->keys())
                ->where('status', '!=', StatutAdherent::Decede->value)->orderBy('matricule')->get(),
            Audience::AppelNonPaye => ($appel = $this->appels->appelEnCours())
                ? Adherent::whereIn('id', $this->appels->statistiques($appel)['non_payes'])->orderBy('matricule')->get()
                : collect(),
        };
    }

    /** @return array<string, int> nombre de destinataires par audience (sauf « un adhérent ») */
    public function comptes(): array
    {
        $n = [];
        foreach (Audience::cases() as $a) {
            if ($a !== Audience::UnAdherent) {
                $n[$a->value] = $this->destinataires($a)->count();
            }
        }

        return $n;
    }

    /** Valeurs des champs personnalisés pour un adhérent. */
    public function variables(Adherent $adherent, ?Call $appel = null): array
    {
        $situation = $this->comptes->situation($adherent);
        $appel ??= $this->appelOuvertDe($adherent);

        return [
            'nom' => $adherent->nom_complet,
            'matricule' => $adherent->matricule,
            'solde' => fcfa($situation->solde),
            'arrieres' => fcfa($situation->arrieres),
            'avance' => fcfa($situation->avance),
            'reste_a_payer' => fcfa($appel ? $this->comptes->resteSurAppel($adherent, $appel) : $situation->resteAPayer()),
            'date_limite' => $appel ? date_fr($appel->due_on) : '—',
            'appel' => $appel?->reference ?? '—',
        ];
    }

    public function apercu(string $texte, Adherent $adherent, ?Call $appel = null): string
    {
        return Gabarit::remplir($texte, $this->variables($adherent, $appel));
    }

    /** Message rédigé par un compte de gestion, envoyé tout de suite ou programmé. */
    public function envoyer(string $objet, string $texte, Audience $audience, Canal $canal, ?int $adherentId, User $par, ?CarbonImmutable $programmeLe = null): Message
    {
        if ($audience === Audience::UnAdherent && ! Adherent::whereKey($adherentId)->exists()) {
            throw ValidationException::withMessages(['adherent_id' => "Choisissez l'adhérent destinataire."]);
        }
        $message = Journal::avec('message.cree', null, fn () => Message::create([
            'subject' => $objet, 'body_template' => $texte, 'audience' => $audience, 'target_adherent_id' => $adherentId,
            'channel' => $canal, 'status' => $programmeLe && $programmeLe->isFuture() ? 'programme' : 'envoye',
            'scheduled_at' => $programmeLe, 'created_by' => $par->id,
        ]));

        if ($message->status === 'envoye') {
            $this->distribuer($message);
        }
        Journal::enregistrer($message->status === 'envoye' ? 'message.envoye' : 'message.programme', $message, null, [
            'objet' => $objet, 'destinataires' => $message->recipients()->count(),
        ], null, $par);

        return $message;
    }

    /** Messages programmés dont l'heure est venue (tâche planifiée). */
    public function envoyerProgrammes(): int
    {
        $n = 0;
        Message::where('status', 'programme')->where('scheduled_at', '<=', now())->get()->each(function (Message $m) use (&$n) {
            Journal::avec('message.envoye', 'Message programmé', fn () => $m->update(['status' => 'envoye']));
            $this->distribuer($m);
            $n++;
        });

        return $n;
    }

    /** Message automatique pour un adhérent (paiement reçu, fin de carence, statut, code PIN). */
    public function automatique(TypeMessageAuto $type, Adherent $adherent, array $extra = [], ?Call $appel = null, Canal $canal = Canal::EspaceEmail): ?Message
    {
        $reglage = AutomaticMessageSetting::find($type->value);
        if (! $reglage || (! $reglage->is_enabled && ! $type->obligatoire())) {
            return null;
        }

        return DB::transaction(function () use ($type, $adherent, $extra, $appel, $canal, $reglage) {
            $message = Message::create([
                'subject' => $reglage->subject, 'body_template' => $reglage->template, 'audience' => Audience::UnAdherent,
                'target_adherent_id' => $adherent->id, 'channel' => $canal, 'automatic_type' => $type->value,
                'call_id' => $appel?->id, 'status' => 'envoye', 'sent_at' => now(),
            ]);
            $this->ajouterDestinataire($message, $adherent, $extra, $appel);

            return $message;
        });
    }

    /** Lancement d'un appel : un message personnel à chaque adhérent concerné. */
    public function appelLance(Call $appel, Canal $canal): ?Message
    {
        $reglage = AutomaticMessageSetting::find(TypeMessageAuto::LancementAppel->value);
        if (! $reglage?->is_enabled) {
            return null;
        }

        return DB::transaction(function () use ($appel, $canal, $reglage) {
            $message = Message::create([
                'subject' => $reglage->subject, 'body_template' => $reglage->template, 'audience' => Audience::Actifs,
                'channel' => $canal, 'automatic_type' => TypeMessageAuto::LancementAppel->value, 'call_id' => $appel->id,
                'status' => 'envoye', 'sent_at' => now(),
            ]);
            CallLine::with('adherent')->where('call_id', $appel->id)->get()->each(fn (CallLine $l) => $this->ajouterDestinataire($message, $l->adherent, [
                'montant_du' => fcfa($l->amount_due),
                'positions' => $l->positions,
            ], $appel));

            return $message;
        });
    }

    /**
     * Rappels avant échéance et retards (tâche quotidienne), une seule fois par appel et par adhérent.
     */
    public function rappelsEtRetards(CarbonImmutable $aujourdhui): int
    {
        $n = 0;
        $rappel = AutomaticMessageSetting::find(TypeMessageAuto::RappelAvantEcheance->value);
        $retard = AutomaticMessageSetting::find(TypeMessageAuto::Retard->value);

        foreach (Call::where('status', 'en_cours')->get() as $appel) {
            $jours = (int) $aujourdhui->diffInDays($appel->due_on, false);
            $type = match (true) {
                $rappel?->is_enabled && $jours === (int) $rappel->days_before => TypeMessageAuto::RappelAvantEcheance,
                $retard?->is_enabled && $jours === -1 => TypeMessageAuto::Retard,
                default => null,
            };
            if (! $type || Message::where('call_id', $appel->id)->where('automatic_type', $type->value)->exists()) {
                continue;
            }
            $nonPayes = $this->appels->statistiques($appel)['non_payes'];
            if ($nonPayes->isEmpty()) {
                continue;
            }
            $reglage = AutomaticMessageSetting::find($type->value);
            DB::transaction(function () use ($appel, $type, $reglage, $nonPayes, $jours, &$n) {
                $message = Message::create([
                    'subject' => $reglage->subject, 'body_template' => $reglage->template,
                    'audience' => $type === TypeMessageAuto::Retard ? Audience::EnRetard : Audience::AppelNonPaye,
                    'channel' => Canal::EspaceEmail, 'automatic_type' => $type->value, 'call_id' => $appel->id,
                    'status' => 'envoye', 'sent_at' => now(),
                ]);
                Adherent::whereIn('id', $nonPayes)->get()->each(function (Adherent $a) use ($message, $appel, $jours, &$n) {
                    $this->ajouterDestinataire($message, $a, ['jours_restants' => max(0, $jours)], $appel);
                    $n++;
                });
            });
        }

        return $n;
    }

    public function tauxLecture(Message $message): int
    {
        $total = $message->recipients()->count();

        return $total > 0 ? (int) floor($message->recipients()->whereNotNull('read_at')->count() * 100 / $total) : 0;
    }

    // ------------------------------------------------------------------

    /** Crée et rend les messages personnels de chaque destinataire, met les e-mails en file. */
    private function distribuer(Message $message): void
    {
        DB::transaction(function () use ($message) {
            $message->update(['sent_at' => now()]);
            $this->destinataires($message->audience, $message->target_adherent_id)
                ->each(fn (Adherent $a) => $this->ajouterDestinataire($message, $a));
        });
    }

    private function ajouterDestinataire(Message $message, Adherent $adherent, array $extra = [], ?Call $appel = null): MessageRecipient
    {
        $valeurs = array_merge($this->variables($adherent, $appel), $extra);
        if ($appel) {
            $valeurs += [
                'date_lancement' => date_fr($appel->launched_on),
                'montant_par_position' => fcfa($appel->amount_per_position),
            ];
        }
        $avecEmail = $message->channel === Canal::EspaceEmail && filled($adherent->email);

        $destinataire = MessageRecipient::create([
            'message_id' => $message->id,
            'adherent_id' => $adherent->id,
            'rendered_subject' => Gabarit::remplir($message->subject, $valeurs),
            'rendered_body' => Gabarit::remplir($message->body_template, $valeurs),
            'email_status' => $avecEmail ? StatutEmail::AEnvoyer : StatutEmail::SansEmail,
        ]);

        if ($avecEmail) {
            $this->emails->mettreEnFile($adherent->email, $destinataire->rendered_subject, $destinataire->rendered_body, 5, $destinataire->id);
        }

        return $destinataire;
    }

    private function appelOuvertDe(Adherent $adherent): ?Call
    {
        return Call::whereIn('id', CallLine::where('adherent_id', $adherent->id)->pluck('call_id'))
            ->where('status', 'en_cours')->orderByDesc('launched_on')->orderByDesc('id')->first();
    }
}
