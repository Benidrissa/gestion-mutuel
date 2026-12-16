<?php

namespace App\Http\Controllers\Adherent;

use App\Enums\StatutPersonne;
use App\Enums\TypeMouvement;
use App\Enums\VisibiliteDocument;
use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\Document;
use App\Models\LedgerEntry;
use App\Models\MessageRecipient;
use App\Models\Payment;
use App\Services\CompteService;
use App\Services\DocumentService;
use App\Services\StatutService;
use App\Support\ContenuSite;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Espace adhérent, en consultation seule. Aucune adresse ne contient l'identifiant d'un adhérent :
 * tout est lu à partir du compte connecté (un reçu est vérifié par la politique de droits).
 */
class EspaceController extends Controller
{
    public function accueil(Request $request, CompteService $comptes, StatutService $statuts): View
    {
        $adherent = $request->user()->adherent->load(['currentBeneficiary', 'persons']);
        $situation = $comptes->situation($adherent);
        $ouverts = $comptes->appels($adherent)->filter(fn ($l) => $l['reste'] > 0)->values();
        $courant = $ouverts->first();
        $detail = null;
        if ($courant) {
            $entree = LedgerEntry::where('adherent_id', $adherent->id)->where('call_id', $courant['appel']->id)->where('type', TypeMouvement::Contribution->value)->first();
            $avanceDeduite = (int) Allocation::where('debit_entry_id', $entree->id)
                ->whereIn('credit_entry_id', LedgerEntry::where('adherent_id', $adherent->id)->whereDate('entry_date', '<', $courant['appel']->launched_on->toDateString())->select('id'))
                ->sum('amount');
            $detail = [
                'positions' => intdiv($courant['du'], max(1, $courant['appel']->amount_per_position)),
                'jours' => (int) CarbonImmutable::today()->diffInDays($courant['appel']->due_on, false),
                'avance_deduite' => $avanceDeduite,
            ];
        }

        return view('adherent.accueil', [
            'adherent' => $adherent,
            'situation' => $situation,
            'courant' => $courant,
            'detail' => $detail,
            'autresOuverts' => $ouverts->slice(1),
            'positions' => $adherent->persons->where('status', StatutPersonne::Active)->count(),
            'actifDepuis' => $statuts->actifDepuis($adherent),
            'notifications' => MessageRecipient::where('adherent_id', $adherent->id)->orderByDesc('created_at')->orderByDesc('id')->limit(3)->get(),
            'commentPayer' => ContenuSite::texte('comment_payer'),
            'documents' => Document::visiblesPour(VisibiliteDocument::pourAdherents())->get(),
        ]);
    }

    /** Documents de la mutuelle : ceux du site public et ceux réservés aux adhérents. */
    public function document(Document $document, DocumentService $documents): StreamedResponse
    {
        abort_unless(in_array($document->visibility->value, VisibiliteDocument::pourAdherents(), true), 404);

        return $documents->telecharger($document);
    }

    public function personnes(Request $request, CompteService $comptes): View
    {
        $adherent = $request->user()->adherent->load(['persons', 'currentBeneficiary']);

        return view('adherent.personnes', [
            'adherent' => $adherent,
            'positions' => $adherent->persons->where('status', StatutPersonne::Active)->count(),
            'frais' => $comptes->fraisInitial($adherent),
        ]);
    }

    public function cotisations(Request $request, CompteService $comptes): View
    {
        $adherent = $request->user()->adherent;

        return view('adherent.cotisations', [
            'situation' => $comptes->situation($adherent),
            'appels' => $comptes->appels($adherent),
            'releve' => $comptes->releve($adherent)->reverse()->values(),
            'paiements' => Payment::where('adherent_id', $adherent->id)->orderByDesc('paid_on')->orderByDesc('id')->get(),
        ]);
    }

    public function notifications(Request $request): View
    {
        return view('adherent.notifications', [
            'notifications' => MessageRecipient::where('adherent_id', $request->user()->adherent_id)
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function toutLu(Request $request): RedirectResponse
    {
        MessageRecipient::where('adherent_id', $request->user()->adherent_id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('ok', 'Toutes les notifications sont marquées comme lues.');
    }

    public function recu(Payment $paiement): View
    {
        $this->authorize('view', $paiement);

        return view('adherent.recu', ['paiement' => $paiement->load(['adherent', 'call', 'annulePar'])]);
    }
}
