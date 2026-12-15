<?php

namespace App\Http\Controllers\Gestion;

use App\Enums\ModePaiement;
use App\Enums\ObjetPaiement;
use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\Call;
use App\Models\Payment;
use App\Models\Phone;
use App\Services\CompteService;
use App\Services\PaiementService;
use App\Support\Telephone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Paiements : seul un compte de gestion enregistre un paiement ; le solde se met à jour aussitôt. */
class PaiementController extends Controller
{
    public function index(Request $request, CompteService $comptes): View
    {
        $adherent = $request->integer('adherent') ? Adherent::find($request->integer('adherent')) : null;
        $q = trim((string) $request->query('q', ''));
        $resultats = collect();
        if (! $adherent && $q !== '') {
            $tel = Telephone::normaliser($q);
            $resultats = Adherent::where(fn ($w) => $w->where('matricule', 'like', '%'.$q.'%')
                ->orWhere('last_name', 'like', '%'.$q.'%')->orWhere('first_names', 'like', '%'.$q.'%')
                ->orWhereRaw(AdherentController::nomComplet().' like ?', ['%'.$q.'%'])
                ->when($tel, fn ($w) => $w->orWhereIn('id', Phone::select('adherent_id')->where('number', $tel))))
                ->orderBy('matricule')->limit(20)->get();
            if ($resultats->count() === 1) {
                $adherent = $resultats->first();
            }
        }

        $situation = $adherent ? $comptes->situation($adherent) : null;
        $appelsOuverts = $adherent ? $comptes->appels($adherent)->filter(fn ($l) => $l['reste'] > 0)->values() : collect();
        $objetPropose = match (true) {
            $situation === null => ObjetPaiement::Contribution,
            $situation->fraisInitialDu > 0 => ObjetPaiement::FraisInitial,
            $situation->arrieres > 0 => ObjetPaiement::Arrieres,
            $situation->contributionEnCours > 0 => ObjetPaiement::Contribution,
            default => ObjetPaiement::Avance,
        };

        return view('gestion.paiements', [
            'adherent' => $adherent, 'q' => $q, 'resultats' => $resultats,
            'situation' => $situation, 'appelsOuverts' => $appelsOuverts, 'objetPropose' => $objetPropose,
            'derniers' => Payment::with(['adherent', 'call', 'auteur'])->orderByDesc('paid_on')->orderByDesc('id')->paginate(20)->withQueryString(),
            'objets' => collect(ObjetPaiement::cases())->mapWithKeys(fn ($o) => [$o->value => $o->libelle()])->all(),
            'modes' => collect(ModePaiement::cases())->mapWithKeys(fn ($m) => [$m->value => $m->libelle()])->all(),
        ]);
    }

    public function store(Request $request, PaiementService $paiements): RedirectResponse
    {
        $this->authorize('create', Payment::class);
        $request->merge(['amount' => preg_replace('/\D/', '', (string) $request->input('amount'))]);
        $v = $request->validate([
            'adherent_id' => ['required', 'integer', 'exists:adherents,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'purpose' => ['required', Rule::enum(ObjetPaiement::class)],
            'call_id' => ['nullable', 'integer', 'exists:calls,id'],
            'method' => ['required', Rule::enum(ModePaiement::class)],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['amount.min' => 'Le montant reçu doit être supérieur à 0 F.', 'paid_on.before_or_equal' => 'La date du paiement ne peut pas être dans le futur.']);

        $adherent = Adherent::findOrFail($v['adherent_id']);
        $paiement = $paiements->enregistrer($adherent, (int) $v['amount'], ObjetPaiement::from($v['purpose']), ModePaiement::from($v['method']),
            CarbonImmutable::parse($v['paid_on']), $request->user(), $v['external_reference'] ?? null, $v['note'] ?? null,
            ! empty($v['call_id']) ? Call::find($v['call_id']) : null);

        return redirect()->route('gestion.paiements.index', ['adherent' => $adherent->id])
            ->with('ok', 'Paiement de '.fcfa($paiement->amount).' enregistré (reçu '.$paiement->receipt_number.'). L’adhérent reçoit une notification « Paiement reçu ».')
            ->with('recu', $paiement->id);
    }

    public function recu(Payment $paiement): View
    {
        $this->authorize('view', $paiement);

        return view('gestion.recu', ['paiement' => $paiement->load(['adherent', 'call', 'auteur', 'annulePar'])]);
    }

    public function annuler(Request $request, Payment $paiement, PaiementService $paiements): RedirectResponse
    {
        $this->authorize('cancel', $paiement);
        $v = $request->validate(['cancel_reason' => ['required', 'string', 'max:500']]);
        $paiements->annuler($paiement, $v['cancel_reason'], $request->user());

        return redirect()->route('gestion.paiements.recu', $paiement)->with('ok', 'Paiement annulé. Il reste visible, barré, avec son motif.');
    }
}
