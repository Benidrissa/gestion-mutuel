<?php

namespace App\Services;

use App\Domain\Adhesion\Positions;
use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\Canal;
use App\Enums\StatutAdherent;
use App\Enums\StatutAppel;
use App\Enums\TypeMessageAuto;
use App\Enums\TypeMouvement;
use App\Models\Adherent;
use App\Models\Allocation;
use App\Models\Call;
use App\Models\CallLine;
use App\Models\Death;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\Journal;
use App\Support\References;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * R4 — Appel de contribution, lancé à la suite d'un décès enregistré (un appel par décès, P9).
 * Somme due par adhérent = positions le jour du lancement × montant par position.
 */
class AppelService
{
    public function __construct(private Parametres $parametres, private CompteService $comptes) {}

    /**
     * Adhérents concernés (P20) : au statut « actif » le jour du lancement ; aussi ceux en carence
     * si le paramètre le prévoit. P4 : l'adhérent endeuillé est exempté si le paramètre le prévoit.
     *
     * @return Collection<int, array{adherent: Adherent, positions: int}>
     */
    public function concernes(CarbonImmutable $date, ?Death $deces = null): Collection
    {
        $statuts = [StatutAdherent::Actif->value];
        if ($this->parametres->oui(Parametre::AppelInclutEnCarence, $date)) {
            $statuts[] = StatutAdherent::EnCarence->value;
        }
        $exempter = $deces && $this->parametres->oui(Parametre::ExempterAdherentEndeuille, $date);
        $parMembre = $this->parametres->oui(Parametre::UnePositionParMembreFamille, $date);

        return Adherent::with('persons')->whereIn('status', $statuts)
            ->when($exempter, fn ($q) => $q->where('id', '!=', $deces->adherent_id))
            ->orderBy('matricule')->get()
            ->map(fn (Adherent $a) => ['adherent' => $a, 'positions' => Positions::aLaDate($a->persons, $date, $parMembre)])
            ->filter(fn ($l) => $l['positions'] > 0)
            ->values();
    }

    /** Aperçu avant lancement : positions, total attendu, exemple, date limite. */
    public function apercu(?Death $deces, ?int $montant = null, ?CarbonImmutable $date = null): array
    {
        $date ??= CarbonImmutable::today();
        $montant ??= $this->parametres->entier(Parametre::MontantParPosition, $date);
        $lignes = $this->concernes($date, $deces);
        $positions = (int) $lignes->sum('positions');
        $exemple = (int) ($lignes->firstWhere('positions', 6)['positions'] ?? $lignes->max('positions') ?? 0);

        return [
            'montant' => $montant,
            'montant_parametre' => $this->parametres->entier(Parametre::MontantParPosition, $date),
            'adherents' => $lignes->count(),
            'positions' => $positions,
            'total' => $positions * $montant,
            'exemple_positions' => $exemple,
            'date_limite' => $date->addDays($this->parametres->entier(Parametre::DelaiPaiementJours, $date)),
            'delai' => $this->parametres->entier(Parametre::DelaiPaiementJours, $date),
        ];
    }

    public function lancer(Death $deces, ?int $montant, User $par, bool $email = true): Call
    {
        $date = CarbonImmutable::today();
        $parametre = $this->parametres->entier(Parametre::MontantParPosition, $date);
        $montant ??= $parametre;

        if ($montant !== $parametre && ! $par->estAdmin()) {
            throw ValidationException::withMessages(['amount_per_position' => "Seul l'administrateur principal peut changer le montant par position (en vigueur : ".fcfa($parametre).').']);
        }
        if ($montant <= 0) {
            throw ValidationException::withMessages(['amount_per_position' => 'Le montant par position doit être supérieur à 0 F.']);
        }
        if (Call::where('death_id', $deces->id)->exists()) {
            throw ValidationException::withMessages(['death_id' => 'Un appel a déjà été lancé pour ce décès.']);
        }

        $dateLimite = $date->addDays($this->parametres->entier(Parametre::DelaiPaiementJours, $date));
        $lignes = $this->concernes($date, $deces);

        try {
            $appel = Journal::avec('appel.lance', null, fn () => DB::transaction(function () use ($deces, $montant, $par, $date, $dateLimite, $lignes) {
                $appel = Call::create([
                    'reference' => References::appel($date),
                    'death_id' => $deces->id,
                    'amount_per_position' => $montant,
                    'launched_on' => $date,
                    'due_on' => $dateLimite,
                    'positions_total' => (int) $lignes->sum('positions'),
                    'expected_total' => (int) $lignes->sum('positions') * $montant,
                    'status' => StatutAppel::EnCours,
                    'created_by' => $par->id,
                ]);

                foreach ($lignes as $l) {
                    $du = $l['positions'] * $montant;
                    $entree = LedgerEntry::create([
                        'adherent_id' => $l['adherent']->id,
                        'entry_date' => $date,
                        'type' => TypeMouvement::Contribution,
                        'label' => 'Appel '.$appel->reference.' ('.$l['positions'].' × '.fcfa($montant).')',
                        'debit' => $du,
                        'due_on' => $dateLimite,
                        'call_id' => $appel->id,
                        'created_by' => $par->id,
                    ]);
                    CallLine::create([
                        'call_id' => $appel->id, 'adherent_id' => $l['adherent']->id,
                        'positions' => $l['positions'], 'amount_due' => $du, 'ledger_entry_id' => $entree->id,
                    ]);
                    $this->comptes->recalculer($l['adherent']); // déduit l'avance éventuelle (R6)
                }

                return $appel;
            }));
        } catch (QueryException $e) {
            // Double clic : l'index unique sur death_id empêche un second appel pour le même décès.
            throw ValidationException::withMessages(['death_id' => 'Un appel a déjà été lancé pour ce décès.']);
        }

        Journal::enregistrer('appel.lance', $appel, null, [
            'reference' => $appel->reference, 'montant_par_position' => $montant, 'adherents' => $lignes->count(),
            'total' => $appel->expected_total, 'date_limite' => $dateLimite->toDateString(),
        ], null, $par);

        app(MessageService::class)->appelLance($appel, $email ? Canal::EspaceEmail : Canal::Espace);

        return $appel;
    }

    public function cloturer(Call $appel, User $par): void
    {
        if ($appel->status === StatutAppel::Clos) {
            return;
        }
        Journal::avec('appel.cloture', null, function () use ($appel, $par) {
            $appel->update(['status' => StatutAppel::Clos, 'closed_at' => now(), 'closed_by' => $par->id, 'updated_by' => $par->id]);
            Journal::enregistrer('appel.cloture', $appel, null, ['reference' => $appel->reference], null, $par);
        });
    }

    /** Collecté, taux, adhérents à jour et restants. */
    public function statistiques(Call $appel): array
    {
        $entrees = LedgerEntry::where('call_id', $appel->id)->where('type', TypeMouvement::Contribution->value)->get(['id', 'debit', 'adherent_id']);
        $paye = Allocation::whereIn('debit_entry_id', $entrees->pluck('id'))
            ->selectRaw('debit_entry_id, SUM(amount) as total')->groupBy('debit_entry_id')->pluck('total', 'debit_entry_id');
        $collecte = (int) $paye->sum();
        $aJour = $entrees->filter(fn ($e) => (int) ($paye[$e->id] ?? 0) >= $e->debit)->count();
        $attendu = (int) $entrees->sum('debit');

        return [
            'attendu' => $attendu,
            'collecte' => $collecte,
            'taux' => $attendu > 0 ? (int) floor($collecte * 100 / $attendu) : 0,
            'a_jour' => $aJour,
            'restants' => $entrees->count() - $aJour,
            'non_payes' => $entrees->filter(fn ($e) => (int) ($paye[$e->id] ?? 0) < $e->debit)->pluck('adherent_id'),
        ];
    }

    /** Appel en cours le plus récent. */
    public function appelEnCours(): ?Call
    {
        return Call::with('death.person')->where('status', StatutAppel::EnCours->value)->orderByDesc('launched_on')->orderByDesc('id')->first();
    }
}
