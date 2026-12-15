<?php

namespace App\Http\Controllers\Gestion;

use App\Enums\DecisionAppui;
use App\Enums\ModePaiement;
use App\Enums\StatutPersonne;
use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\Call;
use App\Models\Death;
use App\Models\Person;
use App\Models\Phone;
use App\Services\AppelService;
use App\Services\DecesService;
use App\Support\Journal;
use App\Support\Telephone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Décès et appels de contribution : déclaration, éligibilité (R8), appui (R9), appel (R4). */
class DecesController extends Controller
{
    public function index(Request $request, DecesService $deces, AppelService $appels): View
    {
        $personne = $request->integer('personne') ? Person::with('adherent')->find($request->integer('personne')) : null;
        $adherent = $personne?->adherent ?? ($request->integer('adherent') ? Adherent::find($request->integer('adherent')) : null);
        $q = trim((string) $request->query('q', ''));
        $resultats = collect();
        if (! $adherent && $q !== '') {
            $tel = Telephone::normaliser($q);
            $resultats = Adherent::where(fn ($w) => $w->where('matricule', 'like', '%'.$q.'%')
                ->orWhereRaw(AdherentController::nomComplet().' like ?', ['%'.$q.'%'])
                ->when($tel, fn ($w) => $w->orWhereIn('id', Phone::select('adherent_id')->where('number', $tel))))
                ->orderBy('matricule')->limit(20)->get();
        }
        $date = $request->filled('date') ? CarbonImmutable::parse($request->query('date')) : CarbonImmutable::today();
        $evaluation = $personne && $personne->status === StatutPersonne::Active ? $deces->evaluer($personne, $date) : null;

        $choisi = $request->integer('deces') ? Death::with(['person', 'adherent', 'call'])->find($request->integer('deces')) : null;
        $apercu = $choisi && ! $choisi->call ? $appels->apercu($choisi, $request->filled('montant') ? (int) $request->query('montant') : null) : null;

        $listeAppels = Call::with('death.person.adherent')->orderByDesc('launched_on')->orderByDesc('id')->limit(30)->get();

        return view('gestion.deces', [
            'q' => $q, 'resultats' => $resultats, 'adherent' => $adherent, 'personne' => $personne, 'date' => $date,
            'personnes' => $adherent ? $adherent->persons()->where('status', StatutPersonne::Active->value)->get() : collect(),
            'evaluation' => $evaluation,
            'choisi' => $choisi, 'apercu' => $apercu,
            'enAttente' => Death::with(['person', 'adherent'])->where('decision', DecisionAppui::EnAttente->value)->orderBy('died_on')->get(),
            'sansAppel' => Death::with(['person', 'adherent'])->doesntHave('call')->orderByDesc('died_on')->limit(10)->get(),
            'aVerser' => Death::with(['person', 'adherent'])->whereIn('decision', [DecisionAppui::Eligible->value, DecisionAppui::AccordeParAdmin->value])->whereNull('paid_on')->orderBy('died_on')->get(),
            'appels' => $listeAppels->map(fn (Call $c) => ['appel' => $c, 'stats' => $appels->statistiques($c)]),
            'derniersDeces' => Death::with(['person', 'adherent'])->orderByDesc('died_on')->limit(20)->get(),
            'modes' => collect(ModePaiement::cases())->mapWithKeys(fn ($m) => [$m->value => $m->libelle()])->all(),
        ]);
    }

    public function store(Request $request, DecesService $deces): RedirectResponse
    {
        $v = $request->validate([
            'person_id' => ['required', 'integer', 'exists:persons,id'],
            'died_on' => ['required', 'date', 'before_or_equal:today'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], ['document.mimes' => 'Le justificatif doit être un PDF ou une photo (JPG, PNG).', 'document.max' => 'Le justificatif ne doit pas dépasser 5 Mo.']);

        $death = $deces->declarer(Person::findOrFail($v['person_id']), CarbonImmutable::parse($v['died_on']), $request->file('document'), $request->user());

        return redirect()->route('gestion.deces.index', ['deces' => $death->id])->with('ok',
            'Décès enregistré. '.($death->decision === DecisionAppui::Eligible ? 'Appui dû : '.fcfa($death->support_amount).' à '.$death->beneficiary_name.'.' : 'Appui en attente de décision de l\'administrateur.').' Vous pouvez lancer l\'appel.');
    }

    public function decider(Request $request, Death $deces, DecesService $service): RedirectResponse
    {
        $v = $request->validate(['accorder' => ['required', 'in:0,1'], 'reason' => ['required', 'string', 'max:500']]);
        $service->decider($deces, $v['accorder'] === '1', $v['reason'], $request->user());

        return back()->with('ok', 'Décision enregistrée et inscrite au journal.');
    }

    public function versement(Request $request, Death $deces, DecesService $service): RedirectResponse
    {
        $v = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'payment_method' => ['required', Rule::enum(ModePaiement::class)]]);
        $service->enregistrerVersement($deces, CarbonImmutable::parse($v['paid_on']), ModePaiement::from($v['payment_method']), $request->user());

        return back()->with('ok', 'Versement de l\'appui enregistré.');
    }

    /** Justificatif : stocké hors du dossier public, servi seulement aux comptes de gestion. */
    public function justificatif(Request $request, Death $deces): StreamedResponse
    {
        abort_unless($deces->document_path && Storage::disk('local')->exists($deces->document_path), 404);
        Journal::enregistrer('deces.justificatif_consulte', $deces, null, null, null, $request->user());

        return Storage::disk('local')->download($deces->document_path, 'justificatif-deces-'.$deces->id.'.'.pathinfo($deces->document_path, PATHINFO_EXTENSION));
    }

    public function lancerAppel(Request $request, AppelService $appels): RedirectResponse
    {
        $montant = preg_replace('/\D/', '', (string) $request->input('amount_per_position'));
        $request->merge(['amount_per_position' => $montant === '' ? null : $montant]);
        $v = $request->validate([
            'death_id' => ['required', 'integer', 'exists:deaths,id'],
            'amount_per_position' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'email' => ['nullable', 'boolean'],
        ]);
        $appel = $appels->lancer(Death::findOrFail($v['death_id']), isset($v['amount_per_position']) ? (int) $v['amount_per_position'] : null, $request->user(), $request->boolean('email'));

        return redirect()->route('gestion.deces.index')->with('ok', "Appel {$appel->reference} lancé : ".pluriel($appel->lines()->count(), 'adhérent concerné', 'adhérents concernés').', total attendu '.fcfa($appel->expected_total).', date limite le '.date_fr($appel->due_on).'. Chaque adhérent a reçu un message personnel.');
    }

    public function cloturer(Request $request, Call $appel, AppelService $appels): RedirectResponse
    {
        $appels->cloturer($appel, $request->user());

        return back()->with('ok', "Appel {$appel->reference} clôturé.");
    }
}
