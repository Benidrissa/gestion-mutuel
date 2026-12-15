<?php

namespace App\Services;

use App\Enums\Relation;
use App\Enums\Role;
use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Enums\TypeMouvement;
use App\Models\Adherent;
use App\Models\Beneficiary;
use App\Models\LedgerEntry;
use App\Models\Person;
use App\Models\Phone;
use App\Models\User;
use App\Support\Journal;
use App\Support\References;
use App\Support\Telephone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reprise des données existantes (P22) : adhérents, personnes et soldes d'ouverture, depuis des
 * fichiers CSV (séparateur « ; », UTF-8, ligne d'en-tête). Voir docs/deploiement.md, annexe B.
 * Les frais initiaux sont considérés comme payés ; la carence se calcule à partir de la date
 * d'adhésion (ou de déclaration) ; un solde d'ouverture négatif est une dette, positif une avance.
 */
class ImportService
{
    public const COLONNES_ADHERENTS = ['matricule', 'nom', 'prenoms', 'date_naissance', 'sexe', 'telephone', 'second_telephone', 'email', 'quartier',
        'date_adhesion', 'statut', 'ayant_droit_nom', 'ayant_droit_lien', 'ayant_droit_telephone', 'solde_ouverture'];

    public const COLONNES_PERSONNES = ['matricule', 'nom', 'lien', 'lien_detail', 'date_naissance', 'sexe', 'date_declaration'];

    public function __construct(private CompteService $comptes, private StatutService $statuts) {}

    /** @return array{importes: int, erreurs: list<string>} */
    public function adherents(string $fichier, bool $essai = false): array
    {
        [$lignes, $erreurs] = $this->lire($fichier, self::COLONNES_ADHERENTS);
        $aujourdhui = CarbonImmutable::today();
        $valides = [];
        foreach ($lignes as $n => $l) {
            $tel = Telephone::normaliser($l['telephone']);
            $adhesion = $this->date($l['date_adhesion']);
            $statut = $l['statut'] === '' ? 'actif' : mb_strtolower($l['statut']);
            $solde = $l['solde_ouverture'] === '' ? 0 : (int) preg_replace('/[^\d-]/', '', $l['solde_ouverture']);
            $probleme = match (true) {
                $l['nom'] === '' => 'nom manquant',
                $tel === null => 'téléphone manquant ou non valable',
                $adhesion === null => "date d'adhésion manquante ou non valable (jj/mm/aaaa)",
                $adhesion->greaterThan($aujourdhui) => "date d'adhésion dans le futur",
                ! in_array($statut, ['actif', 'suspendu', 'parti', 'decede'], true) => "statut inconnu « {$l['statut']} » (actif, suspendu, parti ou decede)",
                $l['matricule'] !== '' && ! preg_match('/^MCSD-\d{4,}$/', $l['matricule']) => 'matricule à la forme MCSD-0042 attendu',
                $l['matricule'] !== '' && Adherent::where('matricule', $l['matricule'])->exists() => "matricule {$l['matricule']} déjà présent",
                $l['ayant_droit_nom'] === '' => "nom de l'ayant droit manquant",
                default => null,
            };
            if ($probleme) {
                $erreurs[] = "Ligne {$n} : {$probleme}.";
            } else {
                $valides[] = $l + ['_tel' => $tel, '_adhesion' => $adhesion, '_statut' => $statut, '_solde' => $solde];
            }
        }
        if ($essai || $erreurs !== []) {
            return ['importes' => 0, 'erreurs' => $erreurs, 'valides' => count($valides)];
        }

        Journal::avec('import.adherents', 'Reprise des données', function () use ($valides, $aujourdhui) {
            DB::transaction(function () use ($valides, $aujourdhui) {
                foreach ($valides as $l) {
                    $this->creerAdherent($l, $aujourdhui);
                }
            });
        });
        Journal::enregistrer('import.adherents', null, null, ['lignes' => count($valides)], 'Reprise des données');

        return ['importes' => count($valides), 'erreurs' => []];
    }

    /** @return array{importes: int, erreurs: list<string>} */
    public function personnes(string $fichier, bool $essai = false): array
    {
        [$lignes, $erreurs] = $this->lire($fichier, self::COLONNES_PERSONNES);
        $valides = [];
        foreach ($lignes as $n => $l) {
            $adherent = Adherent::where('matricule', $l['matricule'])->first();
            $lien = mb_strtolower($l['lien']);
            $date = $this->date($l['date_declaration']);
            $probleme = match (true) {
                ! $adherent => "matricule {$l['matricule']} inconnu (importez d'abord les adhérents)",
                $l['nom'] === '' => 'nom manquant',
                ! in_array($lien, ['conjoint', 'enfant', 'autre'], true) => "lien « {$l['lien']} » inconnu (conjoint, enfant ou autre)",
                $lien === 'autre' && $l['lien_detail'] === '' => 'lien précis manquant (ex. mère)',
                $date === null => 'date de déclaration manquante ou non valable',
                default => null,
            };
            if ($probleme) {
                $erreurs[] = "Ligne {$n} : {$probleme}.";
            } else {
                $valides[] = $l + ['_adherent' => $adherent, '_lien' => Relation::from($lien), '_date' => $date];
            }
        }
        if ($essai || $erreurs !== []) {
            return ['importes' => 0, 'erreurs' => $erreurs, 'valides' => count($valides)];
        }

        Journal::avec('import.personnes', 'Reprise des données', function () use ($valides) {
            DB::transaction(function () use ($valides) {
                foreach ($valides as $l) {
                    Person::create([
                        'adherent_id' => $l['_adherent']->id, 'relation' => $l['_lien'], 'relation_detail' => $l['lien_detail'] ?: null,
                        'is_nuclear_family' => $l['_lien']->estFamilleNucleaire(), 'last_name' => $l['nom'],
                        'birth_date' => $this->date($l['date_naissance']), 'sex' => in_array($l['sexe'], ['F', 'M'], true) ? $l['sexe'] : null,
                        'declared_on' => $l['_date'], 'at_adhesion' => false,
                        'status' => in_array($l['_adherent']->status, [StatutAdherent::Parti, StatutAdherent::Decede], true) ? StatutPersonne::Retiree : StatutPersonne::Active,
                    ]);
                }
                collect($valides)->pluck('_adherent')->unique('id')->each(fn (Adherent $a) => $this->comptes->recalculer($a));
            });
        });
        Journal::enregistrer('import.personnes', null, null, ['lignes' => count($valides)], 'Reprise des données');

        return ['importes' => count($valides), 'erreurs' => []];
    }

    private function creerAdherent(array $l, CarbonImmutable $aujourdhui): void
    {
        if ($l['matricule'] !== '') {
            References::reserverMatricule($l['matricule']);
        }
        $adhesion = $l['_adhesion'];
        $adherent = Adherent::create([
            'matricule' => $l['matricule'] ?: References::matricule(),
            'last_name' => $l['nom'], 'first_names' => $l['prenoms'], 'birth_date' => $this->date($l['date_naissance']),
            'sex' => in_array($l['sexe'], ['F', 'M'], true) ? $l['sexe'] : null, 'neighbourhood' => $l['quartier'] ?: null,
            'email' => $l['email'] ? mb_strtolower($l['email']) : null, 'joined_on' => $adhesion,
            'status' => StatutAdherent::FraisInitialDu, 'status_since' => $adhesion,
        ]);
        $adherent->statusHistory()->create(['new_status' => StatutAdherent::FraisInitialDu->value, 'effective_on' => $adhesion, 'reason' => 'Reprise des données']);
        Phone::create(['adherent_id' => $adherent->id, 'number' => $l['_tel'], 'kind' => 'principal', 'is_current' => true, 'confirmed_on' => $aujourdhui]);
        if ($second = Telephone::normaliser($l['second_telephone'])) {
            Phone::create(['adherent_id' => $adherent->id, 'number' => $second, 'kind' => 'second', 'is_current' => true]);
        }
        Person::create([
            'adherent_id' => $adherent->id, 'relation' => Relation::Principal, 'last_name' => $l['nom'], 'first_names' => $l['prenoms'],
            'birth_date' => $adherent->birth_date, 'sex' => $adherent->sex, 'declared_on' => $adhesion, 'at_adhesion' => true,
        ]);
        Beneficiary::create(['adherent_id' => $adherent->id, 'name' => $l['ayant_droit_nom'], 'relation' => $l['ayant_droit_lien'] ?: 'non précisé',
            'phone' => Telephone::normaliser($l['ayant_droit_telephone']), 'valid_from' => $adhesion]);
        User::create(['role' => Role::Adherent, 'adherent_id' => $adherent->id, 'name' => $adherent->nom_complet, 'login' => $adherent->matricule,
            'email' => $adherent->email, 'is_active' => $l['_statut'] !== 'decede']);

        if ($l['_solde'] !== 0) {
            LedgerEntry::create([
                'adherent_id' => $adherent->id, 'entry_date' => $aujourdhui, 'type' => TypeMouvement::Ajustement,
                'label' => "Solde d'ouverture (reprise des registres)",
                'debit' => max(0, -$l['_solde']), 'credit' => max(0, $l['_solde']), 'due_on' => $aujourdhui,
            ]);
        }
        $this->comptes->recalculer($adherent);
        if ($l['_statut'] !== 'actif') {
            $this->statuts->inscrire($adherent->fresh(), StatutAdherent::from($l['_statut']), $aujourdhui, 'Reprise des données');
        }
    }

    /** @return array{0: array<int, array<string, string>>, 1: list<string>} lignes numérotées comme dans le fichier */
    private function lire(string $fichier, array $colonnes): array
    {
        if (! is_readable($fichier)) {
            return [[], ["Fichier introuvable : {$fichier}"]];
        }
        $f = fopen($fichier, 'r');
        $entete = fgetcsv($f, 0, ';');
        if ($entete === false) {
            return [[], ['Fichier vide.']];
        }
        $entete = array_map(fn ($c) => mb_strtolower(trim(preg_replace('/^\x{FEFF}/u', '', (string) $c))), $entete);
        $manquantes = array_diff($colonnes, $entete);
        if ($manquantes !== []) {
            return [[], ['Colonnes manquantes : '.implode(', ', $manquantes).'.']];
        }
        $lignes = [];
        $n = 1;
        while (($valeurs = fgetcsv($f, 0, ';')) !== false) {
            $n++;
            if ($valeurs === [null] || implode('', $valeurs) === '') {
                continue;
            }
            $lignes[$n] = array_map(fn ($c) => trim((string) ($valeurs[array_search($c, $entete, true)] ?? '')), array_combine($colonnes, $colonnes));
        }
        fclose($f);

        return [$lignes, []];
    }

    private function date(?string $texte): ?CarbonImmutable
    {
        $texte = trim((string) $texte);
        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            try {
                $d = CarbonImmutable::createFromFormat('!'.$format, $texte);
                if ($d && $d->format($format) === $texte) {
                    return $d;
                }
            } catch (Throwable) {
            }
        }

        return null;
    }
}
