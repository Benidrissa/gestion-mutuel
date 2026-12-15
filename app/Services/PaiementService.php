<?php

namespace App\Services;

use App\Enums\ModePaiement;
use App\Enums\ObjetPaiement;
use App\Enums\TypeMessageAuto;
use App\Enums\TypeMouvement;
use App\Models\Adherent;
use App\Models\Call;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\User;
use App\Support\Journal;
use App\Support\References;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Paiements : enregistrés par un compte de gestion, jamais supprimés. Une erreur se corrige
 * par une annulation (administrateur, motif obligatoire), inscrite au journal.
 */
class PaiementService
{
    public function __construct(private CompteService $comptes) {}

    public function enregistrer(
        Adherent $adherent,
        int $montant,
        ObjetPaiement $objet,
        ModePaiement $mode,
        CarbonImmutable $date,
        ?User $par,
        ?string $referenceExterne = null,
        ?string $note = null,
        ?Call $appel = null,
        bool $notifier = true,
    ): Payment {
        if ($montant <= 0) {
            throw ValidationException::withMessages(['amount' => 'Le montant reçu doit être supérieur à 0 F.']);
        }
        if ($date->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['paid_on' => "La date du paiement ne peut pas être dans le futur."]);
        }

        $paiement = Journal::avec('paiement.enregistre', null, fn () => DB::transaction(function () use ($adherent, $montant, $objet, $mode, $date, $par, $referenceExterne, $note, $appel) {
            $paiement = Payment::create([
                'adherent_id' => $adherent->id,
                'amount' => $montant,
                'purpose' => $objet,
                'call_id' => $appel?->id,
                'method' => $mode,
                'paid_on' => $date,
                'receipt_number' => References::recu($date),
                'external_reference' => $referenceExterne ?: null,
                'note' => $note ?: null,
                'created_by' => $par?->id,
            ]);

            LedgerEntry::create([
                'adherent_id' => $adherent->id,
                'entry_date' => $date,
                'type' => TypeMouvement::Paiement,
                'label' => $this->libelle($paiement, $appel),
                'credit' => $montant,
                'payment_id' => $paiement->id,
                'call_id' => $appel?->id,
                'created_by' => $par?->id,
            ]);

            $this->comptes->recalculer($adherent);

            return $paiement;
        }));

        Journal::enregistrer('paiement.enregistre', $paiement, null, [
            'adherent' => $adherent->matricule, 'montant' => $montant, 'recu' => $paiement->receipt_number,
        ], null, $par);

        if ($notifier) {
            app(MessageService::class)->automatique(TypeMessageAuto::PaiementRecu, $adherent, [
                'montant_paiement' => fcfa($montant),
                'date_paiement' => date_fr($date),
                'recu' => $paiement->receipt_number,
            ]);
        }

        return $paiement;
    }

    /** Annulation par l'administrateur : le paiement reste visible, barré, avec son motif. */
    public function annuler(Payment $paiement, string $motif, User $par): void
    {
        if ($paiement->estAnnule()) {
            throw ValidationException::withMessages(['cancel_reason' => 'Ce paiement est déjà annulé.']);
        }
        if (trim($motif) === '') {
            throw ValidationException::withMessages(['cancel_reason' => "Indiquez le motif de l'annulation."]);
        }

        Journal::avec('paiement.annule', $motif, fn () => DB::transaction(function () use ($paiement, $motif, $par) {
            $paiement->update(['cancelled_at' => now(), 'cancelled_by' => $par->id, 'cancel_reason' => $motif]);
            LedgerEntry::create([
                'adherent_id' => $paiement->adherent_id,
                'entry_date' => CarbonImmutable::today(),
                'type' => TypeMouvement::AnnulationPaiement,
                'label' => 'Annulation du paiement '.$paiement->receipt_number.' : '.$motif,
                'debit' => $paiement->amount,
                'payment_id' => $paiement->id,
                'created_by' => $par->id,
            ]);
            $this->comptes->recalculer($paiement->adherent);
        }));

        Journal::enregistrer('paiement.annule', $paiement, ['montant' => $paiement->amount], ['annule' => true], $motif, $par);
    }

    /** Effet sur le compte : solde avant, paiement, solde après. */
    public function apercu(Adherent $adherent, int $montant): array
    {
        $avant = $this->comptes->situation($adherent)->solde;

        return ['avant' => $avant, 'paiement' => $montant, 'apres' => $avant + $montant];
    }

    private function libelle(Payment $paiement, ?Call $appel): string
    {
        $base = 'Paiement '.mb_strtolower($paiement->method->libelle());

        return match ($paiement->purpose) {
            ObjetPaiement::Contribution => $base.($appel ? ' — appel '.$appel->reference : ' — contribution'),
            ObjetPaiement::FraisInitial => $base.' — frais initial',
            ObjetPaiement::Arrieres => $base.' — arriérés',
            ObjetPaiement::Avance => $base.' — avance',
        };
    }
}
