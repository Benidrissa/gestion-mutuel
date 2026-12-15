<?php

namespace App\Services;

use App\Domain\Adhesion\FraisInitial;
use App\Domain\Adhesion\LigneFrais;
use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\ModePaiement;
use App\Enums\ObjetPaiement;
use App\Enums\Relation;
use App\Enums\Role;
use App\Enums\StatutAdherent;
use App\Enums\StatutDemande;
use App\Enums\StatutPersonne;
use App\Enums\TypeMouvement;
use App\Models\Adherent;
use App\Models\Beneficiary;
use App\Models\LedgerEntry;
use App\Models\MembershipRequest;
use App\Models\Person;
use App\Models\Phone;
use App\Models\User;
use App\Support\Journal;
use App\Support\References;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Création d'une adhésion (fiche en 6 sections) et modifications de la fiche : personnes,
 * téléphones (avec historique), ayant droit (avec historique), identité.
 */
class AdhesionService
{
    public function __construct(
        private Parametres $parametres,
        private CompteService $comptes,
        private PaiementService $paiements,
        private StatutService $statuts,
    ) {}

    /** Frais initial calculé à partir des paramètres en vigueur à la date de déclaration (R2). */
    public function lignesFrais(int $nbFamille, array $nomsAutres, CarbonImmutable $date): array
    {
        return FraisInitial::adhesion(
            $nbFamille,
            $nomsAutres,
            $this->parametres->entier(Parametre::FraisParPersonne, $date),
            $this->parametres->entier(Parametre::ForfaitFamille, $date),
            $this->parametres->oui(Parametre::AdherentInclusForfaitFamille, $date),
        );
    }

    /**
     * @param  array{
     *   adherent: array{last_name: string, first_names: string, birth_date: ?string, sex: ?string, phone: string,
     *     second_phone?: ?string, second_phone_owner?: ?string, email?: ?string, neighbourhood?: ?string, joined_on: string, matricule?: ?string},
     *   famille: list<array{name: string, relation: string, birth_date?: ?string, sex?: ?string}>,
     *   autres: list<array{name: string, relation_detail: string, birth_date?: ?string, sex?: ?string}>,
     *   beneficiary: array{name: string, relation: string, phone?: ?string},
     *   paiement?: array{amount?: ?int, method?: ?string},
     *   acces?: array{activation?: bool, provisoire?: bool},
     * }  $d  données validées (téléphones déjà normalisés)
     */
    public function creer(array $d, ?User $par, ?MembershipRequest $demande = null): Adherent
    {
        $a = $d['adherent'];
        $date = CarbonImmutable::parse($a['joined_on']);
        $famille = array_values($d['famille'] ?? []);
        $autres = array_values($d['autres'] ?? []);

        if (Phone::where('number', $a['phone'])->where('is_current', true)->where('kind', 'principal')->exists() && ! ($d['ignorer_doublon_telephone'] ?? false)) {
            throw ValidationException::withMessages(['adherent.phone' => 'Ce numéro est déjà le numéro principal d\'un autre adhérent. Vérifiez qu\'il ne s\'agit pas d\'un doublon.']);
        }

        $adherent = Journal::avec('adhesion.creee', null, fn () => DB::transaction(function () use ($d, $a, $date, $famille, $autres, $par, $demande) {
            $matricule = $a['matricule'] ?? null;
            if ($matricule) {
                References::reserverMatricule($matricule);
            } else {
                $matricule = References::matricule();
            }

            $adherent = Adherent::create([
                'matricule' => $matricule,
                'last_name' => $a['last_name'],
                'first_names' => $a['first_names'],
                'birth_date' => $a['birth_date'] ?? null,
                'sex' => $a['sex'] ?? null,
                'neighbourhood' => $a['neighbourhood'] ?? null,
                'email' => $a['email'] ?? null,
                'joined_on' => $date,
                'status' => StatutAdherent::FraisInitialDu,
                'status_since' => $date,
                'request_id' => $demande?->id,
                'created_by' => $par?->id,
            ]);
            $adherent->statusHistory()->create([
                'old_status' => null, 'new_status' => StatutAdherent::FraisInitialDu->value,
                'effective_on' => $date, 'reason' => 'Adhésion', 'created_by' => $par?->id,
            ]);

            Phone::create(['adherent_id' => $adherent->id, 'number' => $a['phone'], 'kind' => 'principal', 'is_current' => true, 'confirmed_on' => $date, 'created_by' => $par?->id]);
            if (! empty($a['second_phone'])) {
                Phone::create(['adherent_id' => $adherent->id, 'number' => $a['second_phone'], 'kind' => 'second', 'owner_label' => $a['second_phone_owner'] ?? null, 'is_current' => true, 'created_by' => $par?->id]);
            }

            $principal = Person::create([
                'adherent_id' => $adherent->id, 'relation' => Relation::Principal, 'is_nuclear_family' => false,
                'last_name' => $a['last_name'], 'first_names' => $a['first_names'], 'birth_date' => $a['birth_date'] ?? null,
                'sex' => $a['sex'] ?? null, 'declared_on' => $date, 'at_adhesion' => true, 'created_by' => $par?->id,
            ]);
            $membres = array_map(fn ($p) => Person::create([
                'adherent_id' => $adherent->id, 'relation' => Relation::from($p['relation']), 'is_nuclear_family' => true,
                'last_name' => $p['name'], 'birth_date' => $p['birth_date'] ?? null, 'sex' => $p['sex'] ?? null,
                'declared_on' => $date, 'at_adhesion' => true, 'created_by' => $par?->id,
            ]), $famille);
            $autresPersonnes = array_map(fn ($p) => Person::create([
                'adherent_id' => $adherent->id, 'relation' => Relation::Autre, 'relation_detail' => $p['relation_detail'],
                'is_nuclear_family' => false, 'last_name' => $p['name'], 'birth_date' => $p['birth_date'] ?? null,
                'sex' => $p['sex'] ?? null, 'declared_on' => $date, 'at_adhesion' => true, 'created_by' => $par?->id,
            ]), $autres);

            // R2 : une somme due par ligne de frais, avec les paramètres en vigueur à la date d'adhésion.
            $lignes = $this->lignesFrais(count($membres), array_map(fn ($p) => $p->nom_complet.' ('.mb_strtolower($p->relation_detail).')', $autresPersonnes), $date);
            $entreeForfait = null;
            foreach ($lignes as $ligne) {
                if ($ligne->montant === 0) {
                    continue;
                }
                $personne = match ($ligne->type) {
                    LigneFrais::ADHERENT => $principal,
                    LigneFrais::PERSONNE => $autresPersonnes[$ligne->indexAutre],
                    default => null,
                };
                $entree = LedgerEntry::create([
                    'adherent_id' => $adherent->id, 'entry_date' => $date, 'type' => TypeMouvement::FraisInitial,
                    'label' => 'Frais initial — '.$ligne->libelle, 'debit' => $ligne->montant, 'due_on' => $date,
                    'person_id' => $personne?->id, 'created_by' => $par?->id,
                ]);
                if ($ligne->type === LigneFrais::FORFAIT) {
                    $entreeForfait = $entree;
                } else {
                    $personne->update(['fee_entry_id' => $entree->id]);
                }
            }
            foreach ($membres as $m) {
                $m->update(['fee_entry_id' => $entreeForfait?->id]);
            }
            if ($principal->fee_entry_id === null && $entreeForfait) {
                $principal->update(['fee_entry_id' => $entreeForfait->id]); // P2 : adhérent compris dans le forfait
            }

            Beneficiary::create([
                'adherent_id' => $adherent->id, 'name' => $d['beneficiary']['name'], 'relation' => $d['beneficiary']['relation'],
                'phone' => $d['beneficiary']['phone'] ?? null, 'valid_from' => $date, 'created_by' => $par?->id,
            ]);

            User::create([
                'role' => Role::Adherent, 'adherent_id' => $adherent->id, 'name' => $adherent->nom_complet,
                'login' => $matricule, 'email' => $a['email'] ?? null, 'is_active' => true,
                'provisional_requested_at' => ($d['acces']['provisoire'] ?? false) ? now() : null,
                'created_by' => $par?->id,
            ]);

            if ($demande) {
                $demande->update(['status' => StatutDemande::Validee, 'adherent_id' => $adherent->id, 'handled_by' => $par?->id, 'handled_at' => now()]);
            }

            $this->comptes->recalculer($adherent);

            return $adherent;
        }));

        Journal::enregistrer('adhesion.creee', $adherent, null, [
            'matricule' => $adherent->matricule, 'positions' => 1 + count($famille) + count($autres),
            'demande' => $demande?->reference,
        ], null, $par);

        $montant = (int) ($d['paiement']['amount'] ?? 0);
        if ($montant > 0) {
            $this->paiements->enregistrer($adherent, $montant, ObjetPaiement::FraisInitial,
                ModePaiement::from($d['paiement']['method'] ?? 'especes'), min($date, CarbonImmutable::today()), $par, notifier: false);
        }

        if (($d['acces']['activation'] ?? false) && ! empty($a['email'])) {
            app(AccesService::class)->envoyerActivation($adherent->user()->first(), $par);
        }

        return $adherent->fresh();
    }

    /**
     * Ajout d'une personne après l'adhésion (P10) : frais et carence propres à la personne.
     *
     * @param  array{name: string, relation: string, relation_detail?: ?string, birth_date?: ?string, sex?: ?string, declared_on: string}  $p
     */
    public function ajouterPersonne(Adherent $adherent, array $p, ?User $par): Person
    {
        if (in_array($adherent->status, [StatutAdherent::Decede, StatutAdherent::Parti], true)) {
            throw ValidationException::withMessages(['name' => "On ne peut pas ajouter de personne à un adhérent {$adherent->status->libelle()}."]);
        }
        $relation = Relation::from($p['relation']);
        $date = CarbonImmutable::parse($p['declared_on']);

        return Journal::avec('personne.ajoutee', null, fn () => DB::transaction(function () use ($adherent, $p, $relation, $date, $par) {
            $entreeForfait = LedgerEntry::where('adherent_id', $adherent->id)->where('type', TypeMouvement::FraisInitial->value)
                ->whereNull('person_id')->orderBy('id')->first();
            $familleDeclaree = $entreeForfait !== null
                || Person::where('adherent_id', $adherent->id)->where('is_nuclear_family', true)->exists();

            $montant = FraisInitial::ajout($relation, $familleDeclaree,
                $this->parametres->entier(Parametre::FraisParPersonne, $date),
                $this->parametres->entier(Parametre::ForfaitFamille, $date));

            $personne = Person::create([
                'adherent_id' => $adherent->id, 'relation' => $relation, 'relation_detail' => $relation === Relation::Autre ? ($p['relation_detail'] ?? null) : null,
                'is_nuclear_family' => $relation->estFamilleNucleaire(), 'last_name' => $p['name'],
                'birth_date' => $p['birth_date'] ?? null, 'sex' => $p['sex'] ?? null,
                'declared_on' => $date, 'at_adhesion' => false, 'fee_entry_id' => $entreeForfait?->id, 'created_by' => $par?->id,
            ]);

            if ($montant > 0) {
                $libelle = $relation->estFamilleNucleaire() ? 'Frais initial — Famille nucléaire (forfait)' : 'Frais initial — '.$personne->nom_complet;
                $entree = LedgerEntry::create([
                    'adherent_id' => $adherent->id, 'entry_date' => $date, 'type' => TypeMouvement::FraisInitial,
                    'label' => $libelle, 'debit' => $montant, 'due_on' => $date,
                    'person_id' => $relation->estFamilleNucleaire() ? null : $personne->id, 'created_by' => $par?->id,
                ]);
                $personne->update(['fee_entry_id' => $entree->id]);
            } elseif (! $relation->estFamilleNucleaire()) {
                $personne->update(['fee_entry_id' => null]);
            }

            $this->comptes->recalculer($adherent);
            Journal::enregistrer('personne.ajoutee', $personne, null, ['adherent' => $adherent->matricule, 'nom' => $personne->nom_complet, 'frais' => $montant], null, $par);

            return $personne->fresh();
        }));
    }

    /** Retrait d'une personne (hors décès) : elle ne compte plus pour les appels suivants. */
    public function retirerPersonne(Person $personne, CarbonImmutable $date, string $motif, ?User $par): void
    {
        if ($personne->relation === Relation::Principal) {
            throw ValidationException::withMessages(['reason' => "L'adhérent principal ne se retire pas : changez son statut (parti)."]);
        }
        if ($personne->status !== StatutPersonne::Active) {
            throw ValidationException::withMessages(['reason' => "Cette personne n'est plus active."]);
        }
        Journal::avec('personne.retiree', $motif, function () use ($personne, $date, $par, $motif) {
            $personne->update(['status' => StatutPersonne::Retiree, 'status_on' => $date, 'updated_by' => $par?->id]);
            Journal::enregistrer('personne.retiree', $personne, null, ['date' => $date->toDateString()], $motif, $par);
        });
    }

    /** Nouveau numéro : l'ancien reste dans l'historique et la recherche le retrouve. */
    public function changerTelephone(Adherent $adherent, string $kind, ?string $numero, ?string $proprietaire, ?User $par): void
    {
        Journal::avec('telephone.change', null, function () use ($adherent, $kind, $numero, $proprietaire, $par) {
            DB::transaction(function () use ($adherent, $kind, $numero, $proprietaire, $par) {
                $actuel = Phone::where('adherent_id', $adherent->id)->where('kind', $kind)->where('is_current', true)->first();
                if ($actuel && $actuel->number === $numero) {
                    $actuel->update(['owner_label' => $proprietaire, 'confirmed_on' => CarbonImmutable::today(), 'updated_by' => $par?->id]);

                    return;
                }
                $actuel?->update(['is_current' => false, 'replaced_on' => CarbonImmutable::today(), 'updated_by' => $par?->id]);
                if ($numero) {
                    Phone::create([
                        'adherent_id' => $adherent->id, 'number' => $numero, 'kind' => $kind, 'owner_label' => $proprietaire,
                        'is_current' => true, 'confirmed_on' => CarbonImmutable::today(), 'created_by' => $par?->id,
                    ]);
                }
            });
        });
    }

    public function confirmerTelephone(Phone $telephone, ?User $par): void
    {
        Journal::avec('telephone.confirme', null, fn () => $telephone->update(['confirmed_on' => CarbonImmutable::today(), 'updated_by' => $par?->id]));
    }

    /** Nouvel ayant droit : l'ancien est gardé avec sa date de fin (R9 lit l'ayant droit à la date du décès). */
    public function changerAyantDroit(Adherent $adherent, array $b, CarbonImmutable $date, ?User $par): void
    {
        Journal::avec('ayant_droit.change', null, function () use ($adherent, $b, $date, $par) {
            DB::transaction(function () use ($adherent, $b, $date, $par) {
                Beneficiary::where('adherent_id', $adherent->id)->whereNull('valid_to')->get()
                    ->each(fn (Beneficiary $x) => $x->update(['valid_to' => $date, 'updated_by' => $par?->id]));
                Beneficiary::create([
                    'adherent_id' => $adherent->id, 'name' => $b['name'], 'relation' => $b['relation'],
                    'phone' => $b['phone'] ?? null, 'valid_from' => $date, 'created_by' => $par?->id,
                ]);
            });
        });
    }

    /** Ayant droit enregistré à une date. */
    public function ayantDroitA(Adherent $adherent, CarbonImmutable $date): ?Beneficiary
    {
        return Beneficiary::where('adherent_id', $adherent->id)
            ->whereDate('valid_from', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>', $date->toDateString()))
            ->orderByDesc('valid_from')->orderByDesc('id')->first();
    }

    public function modifierIdentite(Adherent $adherent, array $d, ?User $par): void
    {
        Journal::avec('adherent.modifie', null, function () use ($adherent, $d, $par) {
            DB::transaction(function () use ($adherent, $d, $par) {
                $adherent->update([
                    'last_name' => $d['last_name'], 'first_names' => $d['first_names'], 'birth_date' => $d['birth_date'] ?? null,
                    'sex' => $d['sex'] ?? null, 'neighbourhood' => $d['neighbourhood'] ?? null, 'email' => $d['email'] ?? null,
                    'updated_by' => $par?->id,
                ]);
                $adherent->principalPerson?->update([
                    'last_name' => $d['last_name'], 'first_names' => $d['first_names'], 'birth_date' => $d['birth_date'] ?? null, 'sex' => $d['sex'] ?? null,
                ]);
                $adherent->user?->update(['email' => $d['email'] ?? null, 'name' => $adherent->nom_complet]);
            });
        });
    }
}
