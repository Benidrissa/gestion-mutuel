<?php

namespace App\Services;

use App\Domain\Adhesion\Carence;
use App\Domain\Compte\Affectation;
use App\Domain\Compte\Mouvement;
use App\Domain\Compte\Situation;
use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\StatutAdherent;
use App\Enums\TypeMouvement;
use App\Models\Adherent;
use App\Models\Allocation;
use App\Models\Call;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Person;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compte d'un adhérent : registre des mouvements, affectations (R6), solde et situation (R5, R7),
 * dates de paiement complet du frais initial, de fin de carence et statut automatique (R3).
 */
class CompteService
{
    /** Types de sommes dues (débits qui reçoivent des affectations). */
    private const DUES = [TypeMouvement::FraisInitial, TypeMouvement::Contribution, TypeMouvement::Ajustement];

    public function __construct(private Parametres $parametres) {}

    /**
     * Recalcule les affectations de l'adhérent à partir du registre, puis les dates de frais payé
     * et de carence, puis le statut automatique (frais_initial_du → en_carence → actif).
     */
    public function recalculer(Adherent $adherent, ?CarbonImmutable $aujourdhui = null): void
    {
        $aujourdhui ??= CarbonImmutable::today();

        DB::transaction(function () use ($adherent, $aujourdhui) {
            $entrees = $this->entreesValides($adherent);

            $ids = LedgerEntry::where('adherent_id', $adherent->id)->pluck('id');
            Allocation::whereIn('debit_entry_id', $ids)->orWhereIn('credit_entry_id', $ids)->delete();

            $affectations = Affectation::calculer($entrees->map(fn (LedgerEntry $e) => new Mouvement(
                $e->id,
                $e->entry_date->toDateString(),
                $e->debit,
                $e->credit,
                $e->due_on?->toDateString(),
            ))->values()->all());

            $maintenant = now();
            foreach (array_chunk($affectations, 200) as $lot) {
                Allocation::insert(array_map(fn ($a) => [
                    'credit_entry_id' => $a['credit'],
                    'debit_entry_id' => $a['debit'],
                    'amount' => $a['montant'],
                    'allocated_on' => $a['date'],
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ], $lot));
            }

            $this->mettreAJourFraisEtCarence($adherent, $entrees, $affectations, $aujourdhui);
        });
    }

    /** Situation du compte à une date (par défaut aujourd'hui). */
    public function situation(Adherent $adherent, ?CarbonImmutable $date = null): Situation
    {
        $date ??= CarbonImmutable::today();
        $jour = $date->toDateString();

        $entrees = LedgerEntry::where('adherent_id', $adherent->id)->whereDate('entry_date', '<=', $jour)->get();
        $ids = $entrees->pluck('id');
        $recu = Allocation::whereIn('debit_entry_id', $ids)->whereDate('allocated_on', '<=', $jour)
            ->selectRaw('debit_entry_id, SUM(amount) as total')->groupBy('debit_entry_id')->pluck('total', 'debit_entry_id');
        $utilise = Allocation::whereIn('credit_entry_id', $ids)->whereDate('allocated_on', '<=', $jour)
            ->selectRaw('credit_entry_id, SUM(amount) as total')->groupBy('credit_entry_id')->pluck('total', 'credit_entry_id');
        $annules = $this->paiementsAnnules($adherent);

        $solde = (int) $entrees->sum('credit') - (int) $entrees->sum('debit');
        $arrieres = $enCours = $frais = $avance = 0;

        foreach ($entrees as $e) {
            if (in_array($e->type, self::DUES, true) && $e->debit > 0) {
                $reste = $e->debit - (int) ($recu[$e->id] ?? 0);
                if ($e->type === TypeMouvement::FraisInitial) {
                    $frais += $reste;
                } elseif (($e->due_on ?? $e->entry_date)->lessThan($date->startOfDay())) {
                    $arrieres += $reste;
                } else {
                    $enCours += $reste;
                }
            }
            if ($e->credit > 0 && ! ($e->type === TypeMouvement::Paiement && $annules->contains($e->payment_id))) {
                $avance += $e->credit - (int) ($utilise[$e->id] ?? 0);
            }
        }

        return new Situation($solde, $arrieres, $enCours, $frais, $avance);
    }

    /**
     * Relevé de compte : chaque ligne avec le solde après l'opération.
     *
     * @return Collection<int, array{entree: LedgerEntry, solde: int}>
     */
    public function releve(Adherent $adherent): Collection
    {
        $solde = 0;

        return LedgerEntry::with('payment')->where('adherent_id', $adherent->id)
            ->orderBy('entry_date')->orderBy('id')->get()
            ->map(function (LedgerEntry $e) use (&$solde) {
                $solde += $e->credit - $e->debit;

                return ['entree' => $e, 'solde' => $solde];
            });
    }

    /**
     * Appels de contribution de l'adhérent : dû, payé, reste, statut.
     *
     * @return Collection<int, array{appel: Call, du: int, paye: int, reste: int, statut: string, badge: string}>
     */
    public function appels(Adherent $adherent, ?CarbonImmutable $date = null): Collection
    {
        $date ??= CarbonImmutable::today();
        $entrees = LedgerEntry::with('call')->where('adherent_id', $adherent->id)
            ->where('type', TypeMouvement::Contribution->value)->whereNotNull('call_id')
            ->orderByDesc('entry_date')->orderByDesc('id')->get();
        $recu = $this->recuParDebit($entrees->pluck('id'));

        return $entrees->map(function (LedgerEntry $e) use ($recu, $date) {
            $paye = (int) ($recu[$e->id] ?? 0);
            $reste = $e->debit - $paye;
            [$statut, $badge] = match (true) {
                $reste === 0 => ['Payé', 'ok'],
                $e->due_on->lessThan($date->startOfDay()) => ['En retard', 'alert'],
                default => ['À payer', 'warn'],
            };

            return ['appel' => $e->call, 'du' => $e->debit, 'paye' => $paye, 'reste' => $reste, 'statut' => $statut, 'badge' => $badge];
        });
    }

    /** Reste à payer d'un adhérent sur un appel donné. */
    public function resteSurAppel(Adherent $adherent, Call $appel): int
    {
        $entree = LedgerEntry::where('adherent_id', $adherent->id)->where('call_id', $appel->id)
            ->where('type', TypeMouvement::Contribution->value)->first();
        if (! $entree) {
            return 0;
        }

        return $entree->debit - (int) ($this->recuParDebit(collect([$entree->id]))[$entree->id] ?? 0);
    }

    /** Montant payé par l'adhérent pour son frais initial, et date du paiement complet. */
    public function fraisInitial(Adherent $adherent): array
    {
        $entrees = LedgerEntry::where('adherent_id', $adherent->id)->where('type', TypeMouvement::FraisInitial->value)->orderBy('id')->get();
        $recu = $this->recuParDebit($entrees->pluck('id'));

        return [
            'lignes' => $entrees->map(fn (LedgerEntry $e) => ['entree' => $e, 'paye' => (int) ($recu[$e->id] ?? 0)]),
            'total' => (int) $entrees->sum('debit'),
            'paye' => (int) $recu->sum(),
        ];
    }

    /**
     * Arriérés par adhérent à une date, calculés en une requête (listes, tableaux de bord).
     *
     * @return Collection<int, int> adherent_id => arriérés
     */
    public function arrieresParAdherent(?CarbonImmutable $date = null): Collection
    {
        $jour = ($date ?? CarbonImmutable::today())->toDateString();
        $paye = DB::table('allocations')->selectRaw('debit_entry_id, SUM(amount) as paye')->whereDate('allocated_on', '<=', $jour)->groupBy('debit_entry_id');

        return DB::table('ledger_entries as e')
            ->leftJoinSub($paye, 'p', 'p.debit_entry_id', '=', 'e.id')
            ->whereIn('e.type', [TypeMouvement::Contribution->value, TypeMouvement::Ajustement->value])
            ->where('e.debit', '>', 0)
            ->whereDate('e.due_on', '<', $jour)
            ->groupBy('e.adherent_id')
            ->havingRaw('SUM(e.debit - COALESCE(p.paye, 0)) > 0')
            ->selectRaw('e.adherent_id, SUM(e.debit - COALESCE(p.paye, 0)) as arrieres')
            ->pluck('arrieres', 'adherent_id')
            ->map(fn ($v) => (int) $v);
    }

    /** @return Collection<int, int> adherent_id => solde */
    public function soldes(?array $adherentIds = null): Collection
    {
        return DB::table('ledger_entries')
            ->when($adherentIds !== null, fn ($q) => $q->whereIn('adherent_id', $adherentIds))
            ->groupBy('adherent_id')
            ->selectRaw('adherent_id, SUM(credit) - SUM(debit) as solde')
            ->pluck('solde', 'adherent_id')
            ->map(fn ($v) => (int) $v);
    }

    // ------------------------------------------------------------------

    /** Mouvements pris en compte pour les affectations : sans paiement annulé ni annulation. */
    private function entreesValides(Adherent $adherent): Collection
    {
        $annules = $this->paiementsAnnules($adherent);

        return LedgerEntry::where('adherent_id', $adherent->id)->orderBy('entry_date')->orderBy('id')->get()
            ->reject(fn (LedgerEntry $e) => $e->type === TypeMouvement::AnnulationPaiement
                || ($e->type === TypeMouvement::Paiement && $annules->contains($e->payment_id)))
            ->values();
    }

    private function paiementsAnnules(Adherent $adherent): Collection
    {
        return Payment::where('adherent_id', $adherent->id)->whereNotNull('cancelled_at')->pluck('id');
    }

    private function recuParDebit(Collection $ids): Collection
    {
        return Allocation::whereIn('debit_entry_id', $ids)
            ->selectRaw('debit_entry_id, SUM(amount) as total')->groupBy('debit_entry_id')
            ->pluck('total', 'debit_entry_id')->map(fn ($v) => (int) $v);
    }

    /**
     * Dates de paiement complet du frais initial et de fin de carence, pour l'adhérent (frais
     * de l'adhésion) et pour chaque personne ajoutée plus tard (P10), puis statut automatique.
     */
    private function mettreAJourFraisEtCarence(Adherent $adherent, Collection $entrees, array $affectations, CarbonImmutable $aujourdhui): void
    {
        // Date à laquelle chaque somme due a été entièrement réglée.
        $soldeeLe = [];
        $cumul = [];
        foreach ($affectations as $a) {
            $cumul[$a['debit']] = ($cumul[$a['debit']] ?? 0) + $a['montant'];
        }
        $parDebit = [];
        foreach ($affectations as $a) {
            $parDebit[$a['debit']][] = $a;
        }
        foreach ($entrees as $e) {
            if ($e->debit === 0) {
                $soldeeLe[$e->id] = $e->entry_date->toDateString();

                continue;
            }
            $total = 0;
            foreach ($parDebit[$e->id] ?? [] as $a) {
                $total += $a['montant'];
                if ($total >= $e->debit) {
                    $soldeeLe[$e->id] = $a['date'];
                    break;
                }
            }
        }

        $personnes = Person::where('adherent_id', $adherent->id)->get();

        // Frais de l'adhésion : payé quand toutes les sommes des personnes déclarées à l'adhésion le sont.
        $dates = [];
        $complet = true;
        foreach ($personnes->where('at_adhesion', true) as $p) {
            $d = $p->fee_entry_id === null ? $p->declared_on->toDateString() : ($soldeeLe[$p->fee_entry_id] ?? null);
            if ($d === null) {
                $complet = false;
            } else {
                $dates[] = $d;
            }
        }
        $payeLe = $complet && $dates !== [] ? CarbonImmutable::parse(max($dates)) : null;
        $finCarence = $payeLe ? Carence::fin($payeLe, $this->parametres->entier(Parametre::DureeCarenceMois, $payeLe)) : null;

        foreach ($personnes as $p) {
            if ($p->at_adhesion) {
                [$pPaye, $pFin] = [$payeLe, $finCarence];
            } else {
                $d = $p->fee_entry_id === null ? $p->declared_on->toDateString() : ($soldeeLe[$p->fee_entry_id] ?? null);
                $pPaye = $d ? CarbonImmutable::parse(max($d, $p->declared_on->toDateString())) : null;
                $pFin = $pPaye ? Carence::fin($pPaye, $this->parametres->entier(Parametre::DureeCarenceMois, $pPaye)) : null;
            }
            if ($p->initial_fee_paid_on?->toDateString() !== $pPaye?->toDateString() || $p->waiting_ends_on?->toDateString() !== $pFin?->toDateString()) {
                $p->update(['initial_fee_paid_on' => $pPaye, 'waiting_ends_on' => $pFin]);
            }
        }

        if ($adherent->initial_fee_paid_on?->toDateString() !== $payeLe?->toDateString() || $adherent->waiting_ends_on?->toDateString() !== $finCarence?->toDateString()) {
            $adherent->update(['initial_fee_paid_on' => $payeLe, 'waiting_ends_on' => $finCarence]);
        }

        app(StatutService::class)->appliquerStatutAutomatique($adherent->fresh(), $aujourdhui);
    }
}
