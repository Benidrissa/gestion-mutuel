<?php

namespace App\Services;

use App\Domain\Adhesion\Carence;
use App\Domain\Deces\Beneficiaire;
use App\Domain\Deces\Eligibilite;
use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\DecisionAppui;
use App\Enums\ModePaiement;
use App\Enums\Relation;
use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Models\Death;
use App\Models\Person;
use App\Models\User;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Décès : éligibilité (R8), bénéficiaire et montant de l'appui (R9), décision, versement. */
class DecesService
{
    public function __construct(
        private Parametres $parametres,
        private CompteService $comptes,
        private StatutService $statuts,
        private AdhesionService $adhesions,
    ) {}

    /** Vérification automatique, avant enregistrement (aperçu sur l'écran Décès). */
    public function evaluer(Person $personne, CarbonImmutable $date): array
    {
        $adherent = $personne->adherent;
        $estPrincipal = $personne->relation === Relation::Principal;

        $personneActive = $personne->status === StatutPersonne::Active && $personne->declared_on->lessThanOrEqualTo($date);
        // R8.2 : actif à la date D, ou à la veille de son propre décès.
        $statut = $this->statuts->statutA($adherent, $estPrincipal ? $date->subDay() : $date);
        $adherentActif = $statut === StatutAdherent::Actif;
        $carence = Carence::terminee($personne->waiting_ends_on, $date);
        $arrieres = $this->comptes->situation($adherent, $date)->arrieres;

        $eligibilite = Eligibilite::evaluer($personneActive, $adherentActif, $carence, $arrieres, [
            'declaree_le' => date_fr($personne->declared_on),
            'actif_depuis' => date_fr($this->statuts->actifDepuis($adherent) ?? $adherent->waiting_ends_on),
            'statut' => $statut?->libelle() ?? 'aucun statut',
            'fin_carence' => $personne->waiting_ends_on ? date_fr($personne->waiting_ends_on) : null,
        ]);

        $ayantDroit = $this->adhesions->ayantDroitA($adherent, $date);
        $beneficiaire = Beneficiaire::designer($estPrincipal, $adherent->nom_complet,
            $ayantDroit ? $ayantDroit->name.' ('.$ayantDroit->relation.')' : null);

        return [
            'eligibilite' => $eligibilite,
            'beneficiaire' => $beneficiaire,
            'montant' => $this->parametres->entier(Parametre::MontantAppui, $date),
        ];
    }

    public function declarer(Person $personne, CarbonImmutable $date, ?UploadedFile $justificatif, ?User $par): Death
    {
        if ($personne->status !== StatutPersonne::Active || $personne->death()->exists()) {
            throw ValidationException::withMessages(['person_id' => "Cette personne n'est plus active : son décès ou son retrait est déjà enregistré."]);
        }
        if ($date->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['died_on' => 'La date du décès ne peut pas être dans le futur.']);
        }
        if ($date->lessThan($personne->declared_on)) {
            throw ValidationException::withMessages(['died_on' => 'La date du décès est antérieure à la déclaration de la personne.']);
        }

        $evaluation = $this->evaluer($personne, $date);
        $adherent = $personne->adherent;
        $chemin = $justificatif?->store('justificatifs', 'local'); // stockage privé (storage/app/private)

        $deces = Journal::avec('deces.declare', null, fn () => DB::transaction(function () use ($personne, $date, $evaluation, $adherent, $chemin, $par) {
            $deces = Death::create([
                'person_id' => $personne->id,
                'adherent_id' => $adherent->id,
                'died_on' => $date,
                'document_path' => $chemin,
                'eligibility' => $evaluation['eligibilite']->conditions,
                'decision' => $evaluation['eligibilite']->eligible() ? DecisionAppui::Eligible : DecisionAppui::EnAttente,
                'beneficiary_type' => $evaluation['beneficiaire']['type'],
                'beneficiary_name' => $evaluation['beneficiaire']['nom'],
                'support_amount' => $evaluation['montant'],
                'created_by' => $par?->id,
            ]);
            $personne->update(['status' => StatutPersonne::Decedee, 'status_on' => $date, 'updated_by' => $par?->id]);

            return $deces;
        }));

        if ($personne->relation === Relation::Principal && $adherent->status !== StatutAdherent::Decede) {
            $this->statuts->changer($adherent->fresh(), StatutAdherent::Decede, $date, "Décès de l'adhérent principal", $par);
        }

        Journal::enregistrer('deces.declare', $deces, null, [
            'adherent' => $adherent->matricule, 'personne' => $personne->nom_complet, 'date' => $date->toDateString(),
            'decision' => $deces->decision->value,
        ], null, $par);

        return $deces;
    }

    /** P5 : seul le gestionnaire décide d'un appui hors règle, avec un motif inscrit au journal. */
    public function decider(Death $deces, bool $accorder, string $motif, User $admin): void
    {
        if (! $admin->estGestionnaire()) {
            throw ValidationException::withMessages(['reason' => "Seul le gestionnaire décide d'un appui hors règle."]);
        }
        if ($deces->decision !== DecisionAppui::EnAttente) {
            throw ValidationException::withMessages(['reason' => 'Ce décès a déjà une décision.']);
        }
        if (trim($motif) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }
        $decision = $accorder ? DecisionAppui::AccordeParAdmin : DecisionAppui::Refuse;

        Journal::avec('deces.decision', $motif, function () use ($deces, $decision, $motif, $admin) {
            $deces->update(['decision' => $decision, 'decision_reason' => $motif, 'decided_by' => $admin->id, 'decided_at' => now(), 'updated_by' => $admin->id]);
            Journal::enregistrer('deces.decision', $deces, ['decision' => 'en_attente'], ['decision' => $decision->value], $motif, $admin);
        });
    }

    public function enregistrerVersement(Death $deces, CarbonImmutable $date, ModePaiement $mode, User $par): void
    {
        if (! $deces->decision->appuiDu()) {
            throw ValidationException::withMessages(['paid_on' => "L'appui n'est pas accordé : le versement ne peut pas être enregistré."]);
        }
        if ($deces->paid_on !== null) {
            throw ValidationException::withMessages(['paid_on' => 'Le versement est déjà enregistré.']);
        }
        Journal::avec('appui.verse', null, function () use ($deces, $date, $mode, $par) {
            $deces->update(['paid_on' => $date, 'payment_method' => $mode, 'updated_by' => $par->id]);
            Journal::enregistrer('appui.verse', $deces, null, ['montant' => $deces->support_amount, 'date' => $date->toDateString(), 'beneficiaire' => $deces->beneficiary_name], null, $par);
        });
    }
}
