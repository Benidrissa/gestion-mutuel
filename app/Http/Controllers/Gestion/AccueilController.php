<?php

namespace App\Http\Controllers\Gestion;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\DecisionAppui;
use App\Enums\StatutAdherent;
use App\Enums\StatutDemande;
use App\Enums\StatutPersonne;
use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\AuditLog;
use App\Models\Death;
use App\Models\EmailQueueItem;
use App\Models\MembershipRequest;
use App\Models\Person;
use App\Models\Phone;
use App\Models\User;
use App\Services\AppelService;
use App\Services\CompteService;
use App\Support\LibellesJournal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tableau de bord de gestion : indicateurs, appel en cours, « À traiter », dernières opérations. */
class AccueilController extends Controller
{
    public function index(Request $request, CompteService $comptes, AppelService $appels, Parametres $p): View|RedirectResponse
    {
        // Le tableau de bord relève du gestionnaire (et de la consultation, en lecture) :
        // l'administrateur arrive sur la liste des adhérents.
        if ($request->user()->estAdmin()) {
            return redirect()->route('gestion.adherents.index');
        }

        $aujourdhui = CarbonImmutable::today();
        $membres = Adherent::whereNotIn('status', [StatutAdherent::Parti->value, StatutAdherent::Decede->value]);
        $arrieres = $comptes->arrieresParAdherent()->filter(fn ($v, $id) => true);
        $arrieresMembres = $arrieres->only(Adherent::whereKey($arrieres->keys())->where('status', '!=', StatutAdherent::Decede->value)->pluck('id')->all());
        $appel = $appels->appelEnCours();
        $statsAppel = $appel ? $appels->statistiques($appel) : null;
        $mois = $p->entier(Parametre::ConfirmationNumerosMois);

        $aTraiter = array_values(array_filter([
            $this->ligne(MembershipRequest::whereIn('status', [StatutDemande::Nouvelle->value, StatutDemande::ACompleter->value])->count(),
                'demande d\'adhésion en ligne à examiner', 'demandes d\'adhésion en ligne à examiner',
                'Appeler le demandeur, vérifier les informations et le frais initial, puis valider ou refuser.', route('gestion.demandes.index')),
            $this->ligne(Phone::where('kind', 'principal')->where('is_current', true)
                ->whereIn('adherent_id', (clone $membres)->select('id'))
                ->where(fn ($q) => $q->whereNull('confirmed_on')->orWhereDate('confirmed_on', '<', $aujourdhui->subMonths($mois)->toDateString()))->count(),
                "numéro de téléphone non confirmé depuis {$mois} mois", "numéros de téléphone non confirmés depuis {$mois} mois",
                "À vérifier lors du prochain passage ou du prochain paiement de l'adhérent.", route('gestion.adherents.index', ['filtre' => 'a_confirmer'])),
            $this->ligne(Adherent::where('status', StatutAdherent::FraisInitialDu->value)->count(),
                'adhésion en attente du frais initial', 'adhésions en attente du frais initial',
                "Le compte reste inactif tant que le frais initial n'est pas payé en totalité.", route('gestion.adherents.index', ['filtre' => 'frais_initial_du'])),
            $this->ligne(Adherent::where('status', StatutAdherent::EnCarence->value)->whereDate('waiting_ends_on', '<=', $aujourdhui->endOfMonth()->toDateString())->count(),
                'carence se termine ce mois-ci', 'carences se terminent ce mois-ci',
                'Ces adhérents deviendront membres actifs automatiquement à la date prévue.', route('gestion.adherents.index', ['filtre' => 'en_carence'])),
            $this->ligne($arrieresMembres->count(), 'adhérent a des arriérés', 'adhérents ont des arriérés',
                'Appels antérieurs non soldés. Un rappel peut leur être envoyé.', route('gestion.adherents.index', ['filtre' => 'en_retard'])),
            $appel ? $this->ligne($statsAppel['restants'], "adhérent n'a pas encore payé l'appel {$appel->reference}", "adhérents n'ont pas encore payé l'appel {$appel->reference}",
                'Date limite : '.date_fr($appel->due_on).', '.($aujourdhui->lte($appel->due_on) ? 'dans '.pluriel((int) $aujourdhui->diffInDays($appel->due_on), 'jour') : 'passée').'.',
                route('gestion.communications.index')) : null,
            $this->ligne(Death::where('decision', DecisionAppui::EnAttente->value)->count(), 'appui en attente de décision', 'appuis en attente de décision',
                "Une condition du droit à l'appui manque : décidez de l'accorder ou non, avec un motif.", route('gestion.deces.index')),
            $this->ligne(Death::whereIn('decision', [DecisionAppui::Eligible->value, DecisionAppui::AccordeParAdmin->value])->whereNull('paid_on')->count(), 'appui à verser', 'appuis à verser',
                'Enregistrez le versement une fois l’appui remis au bénéficiaire.', route('gestion.deces.index')),
            $this->ligne(User::whereNotNull('provisional_requested_at')->count(), 'code PIN provisoire à générer', 'codes PIN provisoires à générer',
                'Adhérents sans e-mail : générez le code depuis la fiche (Accès en ligne) et remettez-le en main propre.', route('gestion.adherents.index')),
            $this->ligne(Adherent::where('status', StatutAdherent::Parti->value)->whereIn('id', $comptes->soldes()->filter(fn ($s) => $s > 0)->keys())->count(),
                'adhérent parti avec une avance', 'adhérents partis avec une avance', 'Avance à rembourser à la main.', route('gestion.adherents.index', ['filtre' => 'parti'])),
            $this->ligne(EmailQueueItem::where('status', 'echec')->count(), 'e-mail en échec', 'e-mails en échec',
                'Vérifiez l’adresse ou les réglages de la messagerie.', route('gestion.communications.index')),
        ]));

        $operations = AuditLog::with('user')->whereIn('action', LibellesJournal::METIER)->orderByDesc('created_at')->orderByDesc('id')->limit(8)->get()
            ->map(fn (AuditLog $l) => ['date' => $l->created_at, 'operation' => LibellesJournal::operation($l), 'concerne' => LibellesJournal::concerne($l), 'par' => $l->user?->name ?? 'Automatique']);

        $deces = Death::whereNotNull('paid_on');

        return view('gestion.accueil', [
            'adherents' => (clone $membres)->count(),
            'actifs' => Adherent::where('status', StatutAdherent::Actif->value)->count(),
            'personnes' => Person::where('status', StatutPersonne::Active->value)->whereIn('adherent_id', (clone $membres)->select('id'))->count(),
            'casAssistes' => (clone $deces)->count(),
            'montantVerse' => (int) (clone $deces)->sum('support_amount'),
            'arrieresTotal' => (int) $arrieresMembres->sum(),
            'arrieresNombre' => $arrieresMembres->count(),
            'appel' => $appel, 'statsAppel' => $statsAppel,
            'aTraiter' => $aTraiter,
            'operations' => $operations,
        ]);
    }

    private function ligne(int $n, string $singulier, string $pluriel, string $aide, string $lien): ?array
    {
        return $n > 0 ? ['titre' => nombre($n).' '.($n > 1 ? $pluriel : $singulier), 'aide' => $aide, 'lien' => $lien] : null;
    }
}
