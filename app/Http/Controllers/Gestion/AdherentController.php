<?php

namespace App\Http\Controllers\Gestion;

use App\Enums\Relation;
use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReglesAdhesion;
use App\Models\Adherent;
use App\Models\Person;
use App\Models\Phone;
use App\Services\AccesService;
use App\Services\AdhesionService;
use App\Services\CompteService;
use App\Services\StatutService;
use App\Support\Journal;
use App\Support\Telephone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Liste des adhérents, fiche complète et modifications de la fiche. */
class AdherentController extends Controller
{
    public const FILTRES = [
        'tous' => 'Tous', 'actif' => 'Actifs', 'en_carence' => 'En carence', 'frais_initial_du' => 'Frais initial dû',
        'en_retard' => 'En retard', 'suspendu' => 'Suspendus', 'decede' => 'Décédés', 'parti' => 'Partis',
        'a_confirmer' => 'Numéros à confirmer',
    ];

    public function index(Request $request, CompteService $comptes): View
    {
        $filtre = array_key_exists($request->query('filtre'), self::FILTRES) ? $request->query('filtre') : 'tous';
        $q = trim((string) $request->query('q', ''));
        $arrieres = $comptes->arrieresParAdherent();

        $comptesFiltres = [];
        foreach (array_keys(self::FILTRES) as $f) {
            $comptesFiltres[$f] = $this->filtrer(Adherent::query(), $f, $arrieres)->count();
        }

        $requete = $this->filtrer(Adherent::query(), $filtre, $arrieres)->withCount('activePersons');
        if ($q !== '') {
            $tel = Telephone::normaliser($q);
            $chiffres = preg_replace('/\D/', '', $q);
            $requete->where(function ($w) use ($q, $tel, $chiffres) {
                $w->where('matricule', 'like', '%'.$q.'%')
                    ->orWhere('last_name', 'like', '%'.$q.'%')
                    ->orWhere('first_names', 'like', '%'.$q.'%')
                    ->orWhereRaw(self::nomComplet().' like ?', ['%'.$q.'%']);
                if ($tel || strlen($chiffres) >= 4) {
                    // Numéro actuel ou ancien : la recherche parcourt tout l'historique des téléphones.
                    $w->orWhereIn('id', Phone::query()->select('adherent_id')
                        ->where(fn ($p) => $p->where('number', $tel ?? '')->orWhere('number', 'like', '%'.$chiffres.'%')));
                }
            });
        }
        $adherents = $requete->orderBy('matricule')->paginate(25)->withQueryString();

        return view('gestion.adherents', [
            'filtres' => self::FILTRES, 'filtre' => $filtre, 'comptes' => $comptesFiltres, 'q' => $q,
            'adherents' => $adherents, 'arrieres' => $arrieres,
            'soldes' => $comptes->soldes($adherents->pluck('id')->all()),
            'total' => Adherent::count(),
            'personnes' => Person::where('status', StatutPersonne::Active->value)->count(),
        ]);
    }

    /** « Nom Prénoms » en SQL, pour MySQL/MariaDB (production) comme pour SQLite (tests). */
    public static function nomComplet(string $prefixe = ''): string
    {
        return \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite'
            ? "({$prefixe}last_name || ' ' || {$prefixe}first_names)"
            : "CONCAT({$prefixe}last_name, ' ', {$prefixe}first_names)";
    }

    private function filtrer($requete, string $filtre, $arrieres)
    {
        return match ($filtre) {
            'tous' => $requete,
            'en_retard' => $requete->whereIn('id', $arrieres->keys())->where('status', '!=', StatutAdherent::Decede->value),
            'a_confirmer' => $requete->whereIn('status', [StatutAdherent::Actif->value, StatutAdherent::EnCarence->value, StatutAdherent::FraisInitialDu->value, StatutAdherent::Suspendu->value])
                ->whereIn('id', Phone::query()->select('adherent_id')->where('kind', 'principal')->where('is_current', true)
                    ->where(fn ($p) => $p->whereNull('confirmed_on')->orWhereDate('confirmed_on', '<', CarbonImmutable::today()->subMonths(
                        app(\App\Domain\Parametres\Parametres::class)->entier(\App\Domain\Parametres\Parametre::ConfirmationNumerosMois))))),
            default => $requete->where('status', $filtre),
        };
    }

    /** Export CSV lisible par Excel : administrateur seulement, inscrit au journal. */
    public function export(Request $request, CompteService $comptes): StreamedResponse
    {
        $this->authorize('export', Adherent::class);
        Journal::enregistrer('export.adherents', null, null, ['lignes' => Adherent::count()], null, $request->user());
        $arrieres = $comptes->arrieresParAdherent();
        $soldes = $comptes->soldes();

        return response()->streamDownload(function () use ($arrieres, $soldes) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\u{FEFF}");
            fputcsv($f, ['Matricule', 'Nom', 'Prénoms', 'Statut', 'Téléphone', 'E-mail', 'Positions', 'Solde (F)', 'Arriérés (F)', "Date d'adhésion", 'Fin de carence'], ';');
            Adherent::with('currentPhones')->withCount('activePersons')->orderBy('matricule')->chunk(200, function ($lot) use ($f, $arrieres, $soldes) {
                foreach ($lot as $a) {
                    fputcsv($f, [
                        $a->matricule, $a->last_name, $a->first_names, $a->status->libelle(),
                        $a->telephonePrincipal()?->number, $a->email, $a->active_persons_count,
                        $soldes[$a->id] ?? 0, $arrieres[$a->id] ?? 0, date_fr($a->joined_on), date_fr($a->waiting_ends_on),
                    ], ';');
                }
            });
            fclose($f);
        }, 'adherents-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, Adherent $adherent, CompteService $comptes, StatutService $statuts): View
    {
        $adherent->load(['persons.death', 'currentPhones', 'currentBeneficiary', 'user', 'statusHistory.auteur']);
        Journal::enregistrer('adherent.consulte', $adherent, null, null, null, $request->user());

        return view('gestion.fiche', [
            'adherent' => $adherent,
            'situation' => $comptes->situation($adherent),
            'releve' => $comptes->releve($adherent)->reverse()->values(),
            'appels' => $comptes->appels($adherent),
            'telephones' => Phone::with('auteur')->where('adherent_id', $adherent->id)->orderByDesc('created_at')->orderByDesc('id')->get(),
            'ayantsDroit' => $adherent->beneficiaries()->get(),
            'actifDepuis' => $statuts->actifDepuis($adherent),
            'positions' => $adherent->persons->where('status', StatutPersonne::Active)->count(),
            'statuts' => collect(StatutAdherent::manuels())->reject(fn ($s) => $s === $adherent->status)->mapWithKeys(fn ($s) => [$s->value => $s->libelle()])->all(),
        ]);
    }

    public function edit(Adherent $adherent): View
    {
        $this->authorize('update', $adherent);

        return view('gestion.fiche-modifier', ['adherent' => $adherent]);
    }

    public function update(Request $request, Adherent $adherent, AdhesionService $service): RedirectResponse
    {
        $this->authorize('update', $adherent);
        $v = $request->validate([
            'last_name' => ['required', 'string', 'max:100'], 'first_names' => ['required', 'string', 'max:150'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'], 'sex' => ['required', 'in:F,M'],
            'neighbourhood' => ['nullable', 'string', 'max:150'], 'email' => ['nullable', 'email:rfc', 'max:150'],
        ]);
        $v['email'] = filled($v['email'] ?? null) ? mb_strtolower($v['email']) : null;
        $service->modifierIdentite($adherent, $v, $request->user());

        return redirect()->route('gestion.adherents.show', $adherent)->with('ok', 'Fiche modifiée.');
    }

    public function statut(Request $request, Adherent $adherent, StatutService $service): RedirectResponse
    {
        $this->authorize('update', $adherent);
        $v = $request->validate([
            'status' => ['required', Rule::in(array_map(fn ($s) => $s->value, StatutAdherent::manuels()))],
            'effective_on' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $service->changer($adherent, StatutAdherent::from($v['status']), CarbonImmutable::parse($v['effective_on']), $v['reason'], $request->user());

        return back()->with('ok', 'Statut appliqué : '.StatutAdherent::from($v['status'])->libelle().'.');
    }

    public function telephone(Request $request, Adherent $adherent, AdhesionService $service): RedirectResponse
    {
        $this->authorize('update', $adherent);
        $v = $request->validate([
            'kind' => ['required', 'in:principal,second'],
            'number' => [$request->input('kind') === 'principal' ? 'required' : 'nullable', 'string', 'max:25', ReglesAdhesion::regleTelephone()],
            'owner_label' => ['nullable', 'string', 'max:100'],
        ]);
        $service->changerTelephone($adherent, $v['kind'], Telephone::normaliser($v['number'] ?? null), $v['owner_label'] ?? null, $request->user());

        return back()->with('ok', 'Numéro mis à jour. L\'ancien reste dans l\'historique.');
    }

    public function confirmerTelephone(Request $request, Adherent $adherent, Phone $telephone, AdhesionService $service): RedirectResponse
    {
        $this->authorize('update', $adherent);
        abort_unless($telephone->adherent_id === $adherent->id, 404);
        $service->confirmerTelephone($telephone, $request->user());

        return back()->with('ok', 'Numéro marqué comme confirmé aujourd\'hui.');
    }

    public function ayantDroit(Request $request, Adherent $adherent, AdhesionService $service): RedirectResponse
    {
        $this->authorize('update', $adherent);
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'relation' => ['required', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:25', ReglesAdhesion::regleTelephone()],
            'valid_from' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $service->changerAyantDroit($adherent, ['name' => $v['name'], 'relation' => $v['relation'], 'phone' => Telephone::normaliser($v['phone'] ?? null)],
            CarbonImmutable::parse($v['valid_from']), $request->user());

        return back()->with('ok', 'Ayant droit changé. L\'ancien reste dans l\'historique.');
    }

    public function ajouterPersonne(Request $request, Adherent $adherent, AdhesionService $service): RedirectResponse
    {
        $this->authorize('update', $adherent);
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relation' => ['required', Rule::in([Relation::Conjoint->value, Relation::Enfant->value, Relation::Autre->value])],
            'relation_detail' => ['nullable', 'required_if:relation,autre', 'string', 'max:60'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'sex' => ['nullable', 'in:F,M'],
            'declared_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$adherent->joined_on->toDateString()],
        ], ['relation_detail.required_if' => 'Indiquez le lien de la personne (ex. mère, frère).']);
        $personne = $service->ajouterPersonne($adherent, $v, $request->user());

        return back()->with('ok', "{$personne->nom_complet} est déclaré(e). ".($personne->feeEntry && $personne->feeEntry->person_id === $personne->id
            ? 'Frais initial dû : '.fcfa($personne->feeEntry->debit).'.' : 'Pas de frais supplémentaire (famille nucléaire déjà déclarée).'));
    }

    public function retirerPersonne(Request $request, Adherent $adherent, Person $personne, AdhesionService $service): RedirectResponse
    {
        $this->authorize('update', $adherent);
        abort_unless($personne->adherent_id === $adherent->id, 404);
        $v = $request->validate(['reason' => ['required', 'string', 'max:500'], 'status_on' => ['required', 'date', 'before_or_equal:today']]);
        $service->retirerPersonne($personne, CarbonImmutable::parse($v['status_on']), $v['reason'], $request->user());

        return back()->with('ok', "{$personne->nom_complet} est retiré(e) : ne compte plus pour les appels suivants.");
    }

    // ---------- Accès en ligne ----------

    public function renvoyerActivation(Request $request, Adherent $adherent, AccesService $acces): RedirectResponse
    {
        $this->authorize('update', $adherent);
        $acces->envoyerActivation($adherent->user, $request->user());

        return back()->with('ok', "E-mail d'activation envoyé à {$adherent->email}.");
    }

    public function debloquer(Request $request, Adherent $adherent, AccesService $acces): RedirectResponse
    {
        $this->authorize('gererAcces', $adherent);
        $acces->debloquer($adherent->user, $request->user());

        return back()->with('ok', 'Accès débloqué.');
    }

    /** Code provisoire de 48 heures, affiché une seule fois à l'administrateur. */
    public function codeProvisoire(Request $request, Adherent $adherent, AccesService $acces): RedirectResponse
    {
        $this->authorize('gererAcces', $adherent);
        $request->validate(['identite_verifiee' => ['accepted']], ['identite_verifiee.accepted' => "Confirmez d'abord que vous avez vérifié l'identité de l'adhérent."]);
        $code = $acces->genererCodeProvisoire($adherent->user, $request->user(), $request->boolean('par_email'));

        return back()->with('code_provisoire', $code);
    }
}
