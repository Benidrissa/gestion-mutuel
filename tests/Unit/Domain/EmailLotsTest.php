<?php

namespace Tests\Unit\Domain;

use App\Enums\Audience;
use App\Enums\Canal;
use App\Enums\StatutEmail;
use App\Models\Adherent;
use App\Models\EmailQueueItem;
use App\Models\MessageRecipient;
use App\Services\EmailService;
use App\Services\MessageService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Lot 6 — envoi des e-mails par lots selon la limite de l'hébergement (P12). */
class EmailLotsTest extends TestCase
{
    public function test_500_e_mails_respectent_la_limite_par_heure(): void
    {
        Mail::fake();
        $this->le('2026-12-14');
        $service = app(EmailService::class);
        for ($i = 0; $i < 500; $i++) {
            $service->mettreEnFile("adherent{$i}@exemple.com", 'Objet', 'Texte');
        }

        $debut = CarbonImmutable::now();
        $envoyes = 0;
        for ($minute = 0; $minute < 60; $minute++) {   // le planificateur tourne chaque minute
            $envoyes += $service->envoyerLot($debut->addMinutes($minute));
        }

        $this->assertSame(100, $envoyes, '4 lots de 25 par heure');
        $this->assertSame(400, EmailQueueItem::where('status', 'a_envoyer')->count());
    }

    public function test_les_e_mails_urgents_passent_avant_les_messages_groupes(): void
    {
        Mail::fake();
        $service = app(EmailService::class);
        for ($i = 0; $i < 30; $i++) {
            $service->mettreEnFile("a{$i}@exemple.com", 'Message groupé', 'Texte');
        }
        $lien = $service->mettreEnFile('urgent@exemple.com', 'Lien code PIN', 'Texte', EmailService::PRIORITE_URGENT);

        $service->envoyerLot(CarbonImmutable::now());

        $this->assertSame('envoye', $lien->fresh()->status);
    }

    public function test_adherent_sans_e_mail_recoit_seulement_dans_son_espace(): void
    {
        Mail::fake();
        $sans = $this->adherentActif('2025-01-10');
        $avec = $this->adherentActif('2025-01-11');
        $avec->update(['email' => 'avec@exemple.com']);

        app(MessageService::class)->envoyer('Convocation', 'Bonjour {nom}', Audience::Actifs, Canal::EspaceEmail, null, $this->compteGestion());

        $this->assertSame(StatutEmail::SansEmail, MessageRecipient::where('adherent_id', $sans->id)->first()->email_status);
        $this->assertSame(StatutEmail::AEnvoyer, MessageRecipient::where('adherent_id', $avec->id)->latest('id')->first()->email_status);
        $this->assertSame(1, EmailQueueItem::where('to_address', 'avec@exemple.com')->where('subject', 'Convocation')->count());
        $this->assertStringContainsString($sans->nom_complet, MessageRecipient::where('adherent_id', $sans->id)->latest('id')->first()->rendered_body);
    }

    public function test_champs_personnalises(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->payer($a, 2000, '2026-11-01', \App\Enums\ObjetPaiement::Avance);
        app(\App\Services\AppelService::class)->lancer($this->decesFictif('2026-12-02'), 1000, $this->gestionnaire());

        $texte = app(MessageService::class)->apercu('Bonjour {nom}, reste {reste_a_payer} avant le {date_limite}. Solde {solde}, avance {avance}, arriérés {arrieres}. {inconnu}', $a);

        $this->assertSame("Bonjour {$a->nom_complet}, reste 4\u{00A0}000\u{00A0}F avant le 20/12/2026. Solde \u{2212}4\u{00A0}000\u{00A0}F, avance 0\u{00A0}F, arriérés 0\u{00A0}F. {inconnu}", $texte);
    }
}
