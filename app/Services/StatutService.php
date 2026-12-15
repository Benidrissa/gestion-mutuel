<?php

namespace App\Services;

use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Enums\TypeMessageAuto;
use App\Models\Adherent;
use App\Models\AdherentStatusHistory;
use App\Models\Person;
use App\Models\User;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Statuts de l'adhérent : passage automatique frais_initial_du → en_carence → actif (R3),
 * changements manuels (R10) avec date d'effet, motif, historique et journal.
 */
class StatutService
{
    private const AUTOMATIQUES = [StatutAdherent::FraisInitialDu, StatutAdherent::EnCarence, StatutAdherent::Actif];

    /** Statut de l'adhérent à une date, d'après l'historique. */
    public function statutA(Adherent $adherent, CarbonImmutable $date): ?StatutAdherent
    {
        $ligne = AdherentStatusHistory::where('adherent_id', $adherent->id)
            ->whereDate('effective_on', '<=', $date->toDateString())
            ->orderByDesc('effective_on')->orderByDesc('id')->first();

        return $ligne?->new_status;
    }

    /** Date depuis laquelle l'adhérent est actif sans interruption (pour l'affichage). */
    public function actifDepuis(Adherent $adherent): ?CarbonImmutable
    {
        if ($adherent->status !== StatutAdherent::Actif) {
            return null;
        }
        $ligne = AdherentStatusHistory::where('adherent_id', $adherent->id)->where('new_status', StatutAdherent::Actif->value)
            ->orderByDesc('effective_on')->orderByDesc('id')->first();

        return $ligne?->effective_on;
    }

    /**
     * R3 : statut calculé à partir du frais initial et de la carence. Ne touche jamais un
     * adhérent suspendu, décédé ou parti.
     */
    public function appliquerStatutAutomatique(Adherent $adherent, ?CarbonImmutable $aujourdhui = null): void
    {
        $aujourdhui ??= CarbonImmutable::today();
        if (! in_array($adherent->status, self::AUTOMATIQUES, true)) {
            return;
        }

        $cible = match (true) {
            $adherent->initial_fee_paid_on === null => StatutAdherent::FraisInitialDu,
            $adherent->waiting_ends_on->greaterThan($aujourdhui) => StatutAdherent::EnCarence,
            default => StatutAdherent::Actif,
        };
        if ($cible === $adherent->status) {
            return;
        }

        Journal::avec('adherent.statut_automatique', 'Statut automatique (frais initial et carence)', function () use ($adherent, $cible) {
            DB::transaction(function () use ($adherent, $cible) {
                if ($cible === StatutAdherent::FraisInitialDu) {
                    $this->inscrire($adherent, $cible, CarbonImmutable::today(), 'Frais initial à nouveau incomplet (paiement annulé)');

                    return;
                }
                if ($adherent->status === StatutAdherent::FraisInitialDu) {
                    $this->inscrire($adherent, StatutAdherent::EnCarence, $adherent->initial_fee_paid_on, 'Frais initial payé en totalité : début de la carence');
                }
                if ($cible === StatutAdherent::Actif) {
                    $this->inscrire($adherent, StatutAdherent::Actif, $adherent->waiting_ends_on, 'Fin de la période de carence');
                }
            });
        });

        if ($cible === StatutAdherent::Actif) {
            app(MessageService::class)->automatique(TypeMessageAuto::FinCarence, $adherent, [
                'date_fin_carence' => date_fr($adherent->waiting_ends_on),
            ]);
        }
    }

    /**
     * R10 : changement manuel (actif, décédé, parti, suspendu) avec date d'effet et motif.
     * - décédé : plus aucun nouvel appel ; l'appui revient à l'ayant droit (R9) ; accès fermé.
     * - parti (P7) : plus aucun nouvel appel ; arriérés toujours dus ; personnes retirées.
     * - suspendu : plus aucun nouvel appel ni appui tant que dure la suspension.
     */
    public function changer(Adherent $adherent, StatutAdherent $nouveau, CarbonImmutable $effet, string $motif, ?User $par): void
    {
        if (! in_array($nouveau, StatutAdherent::manuels(), true)) {
            throw ValidationException::withMessages(['status' => 'Ce statut se met à jour automatiquement : il ne se choisit pas à la main.']);
        }
        if ($nouveau === $adherent->status) {
            throw ValidationException::withMessages(['status' => "L'adhérent a déjà ce statut."]);
        }
        if (in_array($adherent->status, [StatutAdherent::Decede], true)) {
            throw ValidationException::withMessages(['status' => "L'adhérent est décédé : son statut ne peut plus changer."]);
        }
        if (trim($motif) === '') {
            throw ValidationException::withMessages(['reason' => 'Indiquez le motif du changement de statut.']);
        }

        $ancien = $adherent->status;

        Journal::avec('adherent.statut_change', $motif, function () use ($adherent, $nouveau, $effet, $motif, $par, $ancien) {
            DB::transaction(function () use ($adherent, $nouveau, $effet, $motif, $par) {
                if ($nouveau === StatutAdherent::Decede) {
                    Person::where('adherent_id', $adherent->id)->where('relation', 'principal')->where('status', StatutPersonne::Active->value)
                        ->get()->each(fn (Person $p) => $p->update(['status' => StatutPersonne::Decedee, 'status_on' => $effet, 'updated_by' => $par?->id]));
                    $adherent->user?->update(['is_active' => false]);
                }
                if ($nouveau === StatutAdherent::Parti) {
                    Person::where('adherent_id', $adherent->id)->where('status', StatutPersonne::Active->value)
                        ->get()->each(fn (Person $p) => $p->update(['status' => StatutPersonne::Retiree, 'status_on' => $effet, 'updated_by' => $par?->id]));
                }
                $this->inscrire($adherent, $nouveau, $effet, $motif, $par);
            });
            Journal::enregistrer('adherent.statut_change', $adherent, ['status' => $ancien->value], ['status' => $nouveau->value, 'effective_on' => $effet->toDateString()], $motif, $par);
        });

        if ($nouveau !== StatutAdherent::Decede) {
            app(MessageService::class)->automatique(TypeMessageAuto::ChangementStatut, $adherent->fresh(), [
                'statut' => $nouveau->libelle(),
                'date_statut' => date_fr($effet),
            ]);
        }
    }

    /** Ajoute une ligne d'historique et met à jour le statut courant. */
    public function inscrire(Adherent $adherent, StatutAdherent $nouveau, CarbonImmutable $effet, ?string $motif, ?User $par = null): void
    {
        AdherentStatusHistory::create([
            'adherent_id' => $adherent->id,
            'old_status' => $adherent->status?->value,
            'new_status' => $nouveau->value,
            'effective_on' => $effet,
            'reason' => $motif,
            'created_by' => $par?->id,
        ]);
        $adherent->update(['status' => $nouveau, 'status_since' => $effet, 'updated_by' => $par?->id ?? $adherent->updated_by]);
    }
}
