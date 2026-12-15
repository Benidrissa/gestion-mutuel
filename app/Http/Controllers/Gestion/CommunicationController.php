<?php

namespace App\Http\Controllers\Gestion;

use App\Domain\Messages\Gabarit;
use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\Audience;
use App\Enums\Canal;
use App\Enums\TypeMessageAuto;
use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\AutomaticMessageSetting;
use App\Models\EmailQueueItem;
use App\Models\Message;
use App\Services\MessageService;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Communications : messages personnalisés, messages automatiques, suivi des envois. */
class CommunicationController extends Controller
{
    public function index(Request $request, MessageService $messages, Parametres $p): View
    {
        $cible = $request->integer('adherent') ? Adherent::find($request->integer('adherent')) : null;
        $comptes = $messages->comptes();
        $audiences = [];
        foreach (Audience::cases() as $a) {
            $audiences[$a->value] = $a->libelle().($a === Audience::UnAdherent ? '' : ' ('.($comptes[$a->value] ?? 0).')');
        }
        $envois = Message::withCount([
            'recipients',
            'recipients as lus_count' => fn ($q) => $q->whereNotNull('read_at'),
            'recipients as envoyes_count' => fn ($q) => $q->where('email_status', 'envoye'),
            'recipients as echecs_count' => fn ($q) => $q->where('email_status', 'echec'),
            'recipients as attente_count' => fn ($q) => $q->where('email_status', 'a_envoyer'),
        ])->where(fn ($q) => $q->whereNull('automatic_type')->orWhereIn('automatic_type', [
            TypeMessageAuto::LancementAppel->value, TypeMessageAuto::RappelAvantEcheance->value, TypeMessageAuto::Retard->value,
        ]))->orderByDesc('created_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('gestion.communications', [
            'audiences' => $audiences, 'cible' => $cible,
            'canaux' => collect(Canal::cases())->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])->reverse()->all(),
            'automatiques' => AutomaticMessageSetting::all()->sortBy(fn ($r) => array_search($r->type, TypeMessageAuto::cases(), true)),
            'envois' => $envois,
            'champs' => Gabarit::CHAMPS,
            'file' => [
                'attente' => EmailQueueItem::where('status', 'a_envoyer')->count(),
                'heure' => EmailQueueItem::where('status', 'envoye')->where('sent_at', '>', now()->subHour())->count(),
                'echecs' => EmailQueueItem::where('status', 'echec')->count(),
                'limite' => $p->entier(Parametre::EmailsParLot) * $p->entier(Parametre::LotsParHeure),
            ],
        ]);
    }

    public function store(Request $request, MessageService $messages): RedirectResponse
    {
        $v = $request->validate([
            'audience' => ['required', Rule::enum(Audience::class)],
            'adherent' => ['nullable', 'required_if:audience,un_adherent', 'string', 'max:30'],
            'channel' => ['required', Rule::enum(Canal::class)],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'action' => ['required', 'in:apercu,envoyer,programmer'],
            'scheduled_at' => ['nullable', 'required_if:action,programmer', 'date', 'after:now'],
        ], [
            'adherent.required_if' => "Indiquez le matricule de l'adhérent destinataire.",
            'scheduled_at.required_if' => "Indiquez la date et l'heure d'envoi.",
            'scheduled_at.after' => "La date d'envoi doit être dans le futur.",
        ], ['adherent' => 'adhérent', 'scheduled_at' => "date d'envoi"]);

        $audience = Audience::from($v['audience']);
        $cible = null;
        if ($audience === Audience::UnAdherent) {
            $cible = Adherent::where('matricule', mb_strtoupper(trim($v['adherent'])))->orWhere('id', (int) $v['adherent'])->first();
            if (! $cible) {
                return back()->withInput()->withErrors(['adherent' => "Aucun adhérent avec ce matricule. Exemple : MCSD-0042."]);
            }
        }
        $destinataires = $messages->destinataires($audience, $cible?->id);
        if ($destinataires->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => 'Aucun destinataire dans ce groupe pour le moment.']);
        }

        if ($v['action'] === 'apercu') {
            $exemple = $destinataires->first();

            return back()->withInput()->with('apercu', [
                'nom' => $exemple->nom_complet,
                'objet' => $messages->apercu($v['subject'], $exemple),
                'texte' => $messages->apercu($v['body'], $exemple),
                'nombre' => $destinataires->count(),
            ]);
        }

        $message = $messages->envoyer($v['subject'], $v['body'], $audience, Canal::from($v['channel']), $cible?->id, $request->user(),
            $v['action'] === 'programmer' ? CarbonImmutable::parse($v['scheduled_at']) : null);

        return redirect()->route('gestion.communications.index')->with('ok', $message->status === 'programme'
            ? 'Message programmé pour le '.dateheure_fr($message->scheduled_at).'.'
            : 'Message envoyé à '.pluriel($message->recipients()->count(), 'adhérent').'. Les e-mails partent par lots.');
    }

    public function automatiques(Request $request): RedirectResponse
    {
        $types = array_map(fn ($t) => $t->value, TypeMessageAuto::cases());
        $v = $request->validate([
            'auto' => ['required', 'array'],
            'auto.*.subject' => ['required', 'string', 'max:150'],
            'auto.*.template' => ['required', 'string', 'max:3000'],
            'auto.*.days_before' => ['nullable', 'integer', 'min:1', 'max:15'],
        ], [], ['auto.*.subject' => 'objet', 'auto.*.template' => 'texte', 'auto.*.days_before' => 'nombre de jours']);

        Journal::avec('messages_automatiques.modifies', null, function () use ($v, $types, $request) {
            foreach ($v['auto'] as $type => $donnees) {
                if (! in_array($type, $types, true)) {
                    continue;
                }
                $reglage = AutomaticMessageSetting::find($type);
                $reglage?->update([
                    'is_enabled' => TypeMessageAuto::from($type)->obligatoire() || $request->boolean("actif.{$type}"),
                    'subject' => $donnees['subject'], 'template' => $donnees['template'],
                    'days_before' => $type === TypeMessageAuto::RappelAvantEcheance->value ? ($donnees['days_before'] ?? 3) : null,
                    'updated_by' => $request->user()->id,
                ]);
            }
        });

        return back()->with('ok', 'Messages automatiques enregistrés.');
    }
}
