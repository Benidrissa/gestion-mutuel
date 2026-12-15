<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AutomaticMessageSetting;
use App\Models\EmailQueueItem;
use App\Models\Message;
use App\Models\MessageRecipient;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Lot 6 — Communications. */
class Lot6CommunicationsTest extends TestCase
{
    public function test_apercu_sans_envoi_puis_envoi_aux_actifs(): void
    {
        $sans = $this->adherentActif('2025-01-10');
        $avec = $this->adherentActif('2025-01-11');
        $avec->update(['email' => 'avec@exemple.com']);
        $this->le('2026-12-14');
        $this->enGestion();
        $form = ['audience' => 'actifs', 'channel' => 'espace_email', 'subject' => 'Convocation', 'body' => 'Bonjour {nom}, votre solde est de {solde}.'];

        $this->post('/gestion/communications', $form + ['action' => 'apercu'])->assertSessionHas('apercu');
        $this->assertSame(0, Message::whereNull('automatic_type')->count());
        $this->get('/gestion/communications')->assertSee('Aperçu pour');

        $this->post('/gestion/communications', $form + ['action' => 'envoyer'])->assertSessionHasNoErrors();
        $this->assertSame(2, MessageRecipient::whereHas('message', fn ($q) => $q->where('subject', 'Convocation'))->count());
        $this->assertSame(1, EmailQueueItem::where('subject', 'Convocation')->count());
        $this->assertStringContainsString($sans->nom_complet, MessageRecipient::where('adherent_id', $sans->id)->latest('id')->first()->rendered_body);
    }

    public function test_un_adherent_par_son_matricule(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->enGestion();

        $this->post('/gestion/communications', ['audience' => 'un_adherent', 'adherent' => 'MCSD-9999', 'channel' => 'espace', 'subject' => 'x', 'body' => 'y', 'action' => 'envoyer'])
            ->assertSessionHasErrors('adherent');
        $this->post('/gestion/communications', ['audience' => 'un_adherent', 'adherent' => mb_strtolower($a->matricule), 'channel' => 'espace', 'subject' => 'Bonjour', 'body' => 'Texte', 'action' => 'envoyer'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, MessageRecipient::where('adherent_id', $a->id)->where('rendered_subject', 'Bonjour')->count());
    }

    public function test_message_programme_envoye_par_la_tache_planifiee(): void
    {
        $this->adherentActif('2025-01-10');
        $this->le('2026-12-14');
        $this->enGestion();

        $this->post('/gestion/communications', ['audience' => 'actifs', 'channel' => 'espace', 'subject' => 'AG', 'body' => 'Bonjour', 'action' => 'programmer', 'scheduled_at' => '2026-12-14T18:00'])
            ->assertSessionHasNoErrors();
        $message = Message::where('subject', 'AG')->firstOrFail();
        $this->assertSame('programme', $message->status);
        $this->assertSame(0, $message->recipients()->count());

        $this->travelTo(now()->setTime(18, 1));
        $this->artisan('mcsd:messages-programmes')->assertExitCode(0);
        $this->assertSame('envoye', $message->fresh()->status);
        $this->assertSame(1, $message->recipients()->count());
    }

    public function test_message_automatique_desactivable(): void
    {
        $a = $this->adherentActif('2025-01-10');
        $this->enGestion();
        $auto = AutomaticMessageSetting::all()->mapWithKeys(fn ($r) => [$r->type->value => ['subject' => $r->subject, 'template' => $r->template, 'days_before' => $r->days_before]])->all();
        $actifs = collect($auto)->keys()->reject(fn ($t) => $t === 'paiement_recu')->mapWithKeys(fn ($t) => [$t => '1'])->all();

        $this->post('/gestion/communications/automatiques', ['auto' => $auto, 'actif' => $actifs])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(AutomaticMessageSetting::find('paiement_recu')->is_enabled);
        $this->assertTrue(AutomaticMessageSetting::find('code_pin_modifie')->is_enabled, 'toujours activé');

        $avant = MessageRecipient::where('adherent_id', $a->id)->count();
        $this->payer($a, 1000, now()->toDateString());
        $this->assertSame($avant, MessageRecipient::where('adherent_id', $a->id)->count());
    }

    public function test_envoi_des_e_mails_par_la_tache_planifiee(): void
    {
        Mail::fake();
        app(\App\Services\EmailService::class)->mettreEnFile('a@exemple.com', 'Objet', 'Texte');
        $this->artisan('mcsd:envoyer-emails')->assertExitCode(0);

        $this->assertSame('envoye', EmailQueueItem::first()->status);
    }

    public function test_la_consultation_n_envoie_rien(): void
    {
        $this->adherentActif('2025-01-10');
        $this->enGestion($this->compteGestion(Role::Consultation));

        $this->get('/gestion/communications')->assertOk()->assertDontSee('Nouveau message');
        $this->post('/gestion/communications', ['audience' => 'actifs', 'channel' => 'espace', 'subject' => 'x', 'body' => 'y', 'action' => 'envoyer'])->assertForbidden();
    }
}
