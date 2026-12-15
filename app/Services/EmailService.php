<?php

namespace App\Services;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\StatutEmail;
use App\Models\EmailQueueItem;
use App\Models\MessageRecipient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * File d'envoi des e-mails par lots (P12) : la messagerie de l'hébergement limite le nombre
 * d'e-mails par heure. Au plus [e-mails par lot] par lot, au plus [lots par heure] lots par heure.
 * Les e-mails transactionnels (lien de code PIN, activation) passent avant les messages groupés.
 */
class EmailService
{
    public const PRIORITE_URGENT = 1;
    public const PRIORITE_NORMAL = 5;
    private const ESSAIS_MAX = 3;

    public function __construct(private Parametres $parametres) {}

    public function mettreEnFile(string $a, string $objet, string $texte, int $priorite = self::PRIORITE_NORMAL, ?int $destinataireId = null): EmailQueueItem
    {
        return EmailQueueItem::create([
            'to_address' => $a,
            'subject' => $objet,
            'body' => $texte,
            'priority' => $priorite,
            'message_recipient_id' => $destinataireId,
            'status' => 'a_envoyer',
            'available_at' => now(),
        ]);
    }

    /** Envoie un lot si la limite le permet. Retourne le nombre d'e-mails envoyés. */
    public function envoyerLot(?CarbonImmutable $maintenant = null): int
    {
        $maintenant ??= CarbonImmutable::now();
        $parLot = max(1, $this->parametres->entier(Parametre::EmailsParLot));
        $lotsParHeure = max(1, $this->parametres->entier(Parametre::LotsParHeure));
        $limiteHeure = $parLot * $lotsParHeure;

        $derniereHeure = EmailQueueItem::where('status', 'envoye')->where('sent_at', '>', $maintenant->subHour())->count();
        $dernierEnvoi = EmailQueueItem::where('status', 'envoye')->max('sent_at');
        $intervalle = intdiv(60, $lotsParHeure);
        if ($dernierEnvoi && CarbonImmutable::parse($dernierEnvoi)->greaterThan($maintenant->subMinutes($intervalle))) {
            // Un lot est déjà parti dans l'intervalle ; seuls les e-mails urgents passent, dans la limite horaire.
            $parLot = min($parLot, max(0, $limiteHeure - $derniereHeure));
            $a = EmailQueueItem::where('status', 'a_envoyer')->where('priority', self::PRIORITE_URGENT)
                ->where('available_at', '<=', $maintenant)->orderBy('id')->limit($parLot)->get();

            return $this->envoyer($a, $maintenant);
        }

        $possible = min($parLot, $limiteHeure - $derniereHeure);
        if ($possible <= 0) {
            return 0;
        }
        $a = EmailQueueItem::where('status', 'a_envoyer')->where('available_at', '<=', $maintenant)
            ->orderBy('priority')->orderBy('id')->limit($possible)->get();

        return $this->envoyer($a, $maintenant);
    }

    private function envoyer($elements, CarbonImmutable $maintenant): int
    {
        $envoyes = 0;
        foreach ($elements as $e) {
            try {
                Mail::raw($e->body."\n\n— ".config('mcsd.nom')."\nMessage automatique : pour toute question, contactez le gestionnaire.",
                    fn ($m) => $m->to($e->to_address)->subject($e->subject));
                $e->update(['status' => 'envoye', 'sent_at' => $maintenant, 'attempts' => $e->attempts + 1, 'last_error' => null]);
                $this->suivi($e, StatutEmail::Envoye, $maintenant);
                $envoyes++;
            } catch (Throwable $ex) {
                $essais = $e->attempts + 1;
                $e->update([
                    'attempts' => $essais,
                    'last_error' => mb_substr($ex->getMessage(), 0, 500),
                    'status' => $essais >= self::ESSAIS_MAX ? 'echec' : 'a_envoyer',
                    'available_at' => $maintenant->addMinutes(15 * $essais),
                ]);
                if ($essais >= self::ESSAIS_MAX) {
                    $this->suivi($e, StatutEmail::Echec, null);
                }
                report($ex);
            }
        }

        return $envoyes;
    }

    private function suivi(EmailQueueItem $e, StatutEmail $statut, ?CarbonImmutable $le): void
    {
        if ($e->message_recipient_id) {
            MessageRecipient::whereKey($e->message_recipient_id)->update(['email_status' => $statut->value, 'emailed_at' => $le]);
        }
    }
}
