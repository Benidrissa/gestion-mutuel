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
use App\Support\Xlsx\ClasseurIllisible;
use App\Support\Xlsx\Lecteur;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reprise des données existantes (P22) : adhérents, personnes déclarées et soldes d'ouverture.
 *
 * - Classeur Excel (.xlsx) rempli à partir du modèle (ModeleImport) : feuilles « Adhérents » et
 *   « Personnes », importées ensemble. Écran « Reprise des données » du gestionnaire, ou
 *   `php artisan mcsd:importer classeur fichier.xlsx`.
 * - Fichiers CSV (séparateur « ; », UTF-8, ligne d'en-tête), en ligne de commande.
 *
 * Tout le fichier est vérifié avant d'écrire : tant qu'il reste une erreur, rien n'est enregistré.
 * Les frais initiaux sont considérés comme payés ; la carence se calcule à partir de la date
 * d'adhésion (ou de déclaration) ; un solde d'ouverture négatif est une dette, positif une avance.
 */
class ImportService
{
    /** Lignes au plus par feuille : au-delà, découper le fichier (une page web a un temps limité). */
    public const MAX_LIGNES = 2000;

    public const FEUILLE_ADHERENTS = 'Adhérents';

    public const FEUILLE_PERSONNES = 'Personnes';

    /** Fichiers déposés en attente de confirmation, sur le disque local (non public). */
    public const DOSSIER = 'reprise';

    /**
     * Colonnes : clé (en-tête des fichiers CSV) => libellé (en-tête du modèle Excel), obligatoire,
     * format dans le modèle, valeurs proposées, exemple et explication (feuille « Lisez-moi »).
     */
    public const ADHERENTS = [
        'matricule' => ['libelle' => 'Matricule', 'obligatoire' => false, 'format' => 'texte', 'exemple' => 'MCSD-0042',
            'aide' => 'Celui des reçus et des cartes (forme MCSD-0042). Laissé vide, le site attribue un nouveau matricule, mais l’adhérent ne peut alors pas avoir de personnes dans la feuille « Personnes ».'],
        'nom' => ['libelle' => 'Nom', 'obligatoire' => true, 'format' => 'texte', 'exemple' => 'KOFFI', 'aide' => 'Nom de famille de l’adhérent principal.'],
        'prenoms' => ['libelle' => 'Prénoms', 'obligatoire' => false, 'format' => 'texte', 'exemple' => 'Aya Marie', 'aide' => ''],
        'date_naissance' => ['libelle' => 'Date de naissance', 'obligatoire' => false, 'format' => 'date', 'exemple' => '14/03/1970', 'aide' => 'jj/mm/aaaa.'],
        'sexe' => ['libelle' => 'Sexe', 'obligatoire' => false, 'format' => 'liste', 'valeurs' => ['F', 'M'], 'exemple' => 'F', 'aide' => 'F ou M.'],
        'telephone' => ['libelle' => 'Téléphone', 'obligatoire' => true, 'format' => 'texte', 'exemple' => '07 00 00 00 42',
            'aide' => 'Numéro actuel, avec le 0 du début (07 00 00 00 42) ou l’indicatif (+225 07 00 00 00 42).'],
        'second_telephone' => ['libelle' => 'Second téléphone', 'obligatoire' => false, 'format' => 'texte', 'exemple' => '', 'aide' => 'Même format que le téléphone.'],
        'email' => ['libelle' => 'E-mail', 'obligatoire' => false, 'format' => 'texte', 'exemple' => '', 'aide' => 'Sert à envoyer le lien d’activation de l’espace adhérent.'],
        'quartier' => ['libelle' => 'Quartier', 'obligatoire' => false, 'format' => 'texte', 'exemple' => 'Cocody', 'aide' => ''],
        'date_adhesion' => ['libelle' => 'Date d’adhésion', 'obligatoire' => true, 'format' => 'date', 'exemple' => '10/01/2019',
            'aide' => 'jj/mm/aaaa, pas dans le futur. Point de départ de la carence.'],
        'statut' => ['libelle' => 'Statut', 'obligatoire' => false, 'format' => 'liste', 'valeurs' => ['actif', 'suspendu', 'parti', 'décédé'], 'exemple' => 'actif',
            'aide' => 'actif (si la case est vide), suspendu, parti ou décédé.'],
        'ayant_droit_nom' => ['libelle' => 'Ayant droit : nom', 'obligatoire' => true, 'format' => 'texte', 'exemple' => 'KOFFI Jean',
            'aide' => 'Personne qui reçoit l’appui au décès de l’adhérent principal.'],
        'ayant_droit_lien' => ['libelle' => 'Ayant droit : lien', 'obligatoire' => false, 'format' => 'texte', 'exemple' => 'frère', 'aide' => 'Ex. frère, fille, épouse.'],
        'ayant_droit_telephone' => ['libelle' => 'Ayant droit : téléphone', 'obligatoire' => false, 'format' => 'texte', 'exemple' => '05 00 00 00 11', 'aide' => 'Même format que le téléphone.'],
        'solde_ouverture' => ['libelle' => 'Solde d’ouverture (F)', 'obligatoire' => false, 'format' => 'montant', 'exemple' => '-3000',
            'aide' => 'Ce que l’adhérent doit, en négatif (-3000), ou son avance, en positif (2000). Francs CFA sans décimales ; vide = 0.'],
    ];

    public const PERSONNES = [
        'matricule' => ['libelle' => 'Matricule de l’adhérent', 'obligatoire' => true, 'format' => 'texte', 'exemple' => 'MCSD-0042',
            'aide' => 'Matricule de l’adhérent principal : dans la feuille « Adhérents » ou déjà enregistré sur le site.'],
        'nom' => ['libelle' => 'Nom et prénoms', 'obligatoire' => true, 'format' => 'texte', 'exemple' => 'KOFFI Junior', 'aide' => ''],
        'lien' => ['libelle' => 'Lien', 'obligatoire' => true, 'format' => 'liste', 'valeurs' => ['conjoint', 'enfant', 'autre'], 'exemple' => 'enfant', 'aide' => 'conjoint, enfant ou autre.'],
        'lien_detail' => ['libelle' => 'Lien précis', 'obligatoire' => false, 'format' => 'texte', 'exemple' => 'Mère', 'aide' => 'Obligatoire si le lien est « autre » (ex. mère, neveu).'],
        'date_naissance' => ['libelle' => 'Date de naissance', 'obligatoire' => false, 'format' => 'date', 'exemple' => '03/09/2012', 'aide' => 'jj/mm/aaaa.'],
        'sexe' => ['libelle' => 'Sexe', 'obligatoire' => false, 'format' => 'liste', 'valeurs' => ['F', 'M'], 'exemple' => 'M', 'aide' => 'F ou M.'],
        'date_declaration' => ['libelle' => 'Date de déclaration', 'obligatoire' => true, 'format' => 'date', 'exemple' => '10/01/2019',
            'aide' => 'jj/mm/aaaa, au plus tôt la date d’adhésion. Point de départ de la carence de la personne.'],
    ];

    private const STATUTS = ['actif', 'suspendu', 'parti', 'decede'];

    public function __construct(private CompteService $comptes, private StatutService $statuts) {}

    /** Classeur Excel du modèle : feuilles « Adhérents » puis « Personnes », vérifiées et importées ensemble. */
    public function classeur(string $fichier, bool $essai = false, ?string $motif = null): RapportImport
    {
        $rapport = new RapportImport;
        try {
            $feuilles = Lecteur::lire($fichier);
        } catch (ClasseurIllisible $e) {
            $rapport->erreur(null, null, $e->getMessage());

            return $rapport;
        }
        $adherents = $this->feuille($feuilles, self::FEUILLE_ADHERENTS);
        $personnes = $this->feuille($feuilles, self::FEUILLE_PERSONNES);
        if ($adherents === null && $personnes === null) {
            $rapport->erreur(null, null, 'Ce classeur n’a ni feuille « Adhérents » ni feuille « Personnes » : partez du modèle à télécharger sur la page « Reprise des données ».');

            return $rapport;
        }
        if ($personnes === null) {
            $rapport->avertissement(self::FEUILLE_PERSONNES, null, 'feuille absente : aucune personne déclarée ne sera importée');
        }
        $lignesA = $adherents === null ? [] : $this->lignesDeFeuille($adherents, self::ADHERENTS, self::FEUILLE_ADHERENTS, $rapport);
        $lignesP = $personnes === null ? [] : $this->lignesDeFeuille($personnes, self::PERSONNES, self::FEUILLE_PERSONNES, $rapport);

        return $this->traiter($lignesA, $lignesP, true, $rapport, $essai, 'import.classeur', $motif ?? 'Reprise des données (classeur Excel)');
    }

    /** Fichier CSV des adhérents (ligne de commande). */
    public function adherents(string $fichier, bool $essai = false): RapportImport
    {
        $rapport = new RapportImport;
        $lignes = $this->lireCsv($fichier, self::ADHERENTS, $rapport);

        return $this->traiter($lignes, [], false, $rapport, $essai, 'import.adherents', 'Reprise des données');
    }

    /** Fichier CSV des personnes déclarées (ligne de commande), pour des adhérents déjà enregistrés. */
    public function personnes(string $fichier, bool $essai = false): RapportImport
    {
        $rapport = new RapportImport;
        $lignes = $this->lireCsv($fichier, self::PERSONNES, $rapport);

        return $this->traiter([], $lignes, false, $rapport, $essai, 'import.personnes', 'Reprise des données');
    }

    /** Supprime les fichiers déposés depuis plus d'un jour et jamais importés (données personnelles). */
    public function purger(?CarbonImmutable $maintenant = null): int
    {
        $limite = ($maintenant ?? CarbonImmutable::now())->subDay()->getTimestamp();
        $disque = Storage::disk('local');
        $n = 0;
        foreach ($disque->files(self::DOSSIER) as $f) {
            if ($disque->lastModified($f) < $limite) {
                $disque->delete($f);
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  array<int, array<string, string>>  $lignesA  lignes d'adhérents, numérotées comme dans le fichier
     * @param  array<int, array<string, string>>  $lignesP  lignes de personnes
     */
    private function traiter(array $lignesA, array $lignesP, bool $classeur, RapportImport $r, bool $essai, string $action, string $motif): RapportImport
    {
        if ($r->erreurs !== []) {
            return $r; // structure du fichier (colonnes, taille) : inutile d'aller plus loin
        }
        if ($lignesA === [] && $lignesP === []) {
            $r->erreur(null, null, 'Aucune ligne à importer : le fichier est vide sous la ligne d’en-tête.');

            return $r;
        }
        $site = Adherent::query()->get(['id', 'matricule', 'joined_on', 'status'])->keyBy('matricule');
        [$adherents, $dansLeFichier] = $this->verifierAdherents($lignesA, $classeur ? self::FEUILLE_ADHERENTS : null, $site, $r);
        $personnes = $this->verifierPersonnes($lignesP, $classeur ? self::FEUILLE_PERSONNES : null, $site, $dansLeFichier, $r);
        if ($essai || $r->erreurs !== []) {
            return $r;
        }

        $this->enregistrer($adherents, $personnes, $action, $motif);
        $r->importe = true;

        return $r;
    }

    /**
     * Rend les lignes valables, et les matricules du fichier (même ceux des lignes en erreur).
     *
     * @param  Collection<string, Adherent>  $site  adhérents déjà enregistrés, par matricule
     * @return array{0: list<array<string, mixed>>, 1: array<string, array{ligne: int, adhesion: ?CarbonImmutable}>}
     */
    private function verifierAdherents(array $lignes, ?string $feuille, Collection $site, RapportImport $r): array
    {
        $matriculeDe = $site->pluck('matricule', 'id');
        $telephones = Phone::where('is_current', true)->pluck('adherent_id', 'number');
        $valides = [];
        $dansLeFichier = [];
        $telephonesVus = [];
        foreach ($lignes as $n => $l) {
            $p = [];
            $matricule = mb_strtoupper($l['matricule']);
            if ($matricule !== '') {
                if (! preg_match('/^MCSD-\d{4,}$/', $matricule)) {
                    $p[] = "matricule « {$l['matricule']} » à la forme MCSD-0042 attendu";
                } elseif ($site->has($matricule)) {
                    $p[] = "matricule {$matricule} déjà présent sur le site";
                } elseif (isset($dansLeFichier[$matricule])) {
                    $p[] = "matricule {$matricule} déjà utilisé à la ligne {$dansLeFichier[$matricule]['ligne']}";
                }
            }
            if ($l['nom'] === '') {
                $p[] = 'nom manquant';
            }
            $telephone = $this->telephone($l['telephone'], 'téléphone', true, $p);
            $second = $this->telephone($l['second_telephone'], 'second téléphone', false, $p);
            $email = $this->email($l['email'], $p);
            $naissance = $this->date($l['date_naissance'], 'date de naissance', false, $p);
            $adhesion = $this->date($l['date_adhesion'], 'date d’adhésion', true, $p);
            $sexe = $this->sexe($l['sexe'], $p);
            $statut = $this->statut($l['statut'], $p);
            if ($l['ayant_droit_nom'] === '') {
                $p[] = 'nom de l’ayant droit manquant';
            }
            $telephoneAyantDroit = $this->telephone($l['ayant_droit_telephone'], 'téléphone de l’ayant droit', false, $p);
            $solde = $this->montant($l['solde_ouverture'], $p);

            if ($matricule !== '' && ! isset($dansLeFichier[$matricule])) {
                $dansLeFichier[$matricule] = ['ligne' => $n, 'adhesion' => $adhesion];
            }
            foreach ($p as $message) {
                $r->erreur($feuille, $n, $message);
            }
            if ($telephone !== null) {
                if (isset($telephones[$telephone])) {
                    $r->avertissement($feuille, $n, "téléphone déjà enregistré pour {$matriculeDe[$telephones[$telephone]]} : vérifiez qu’il ne s’agit pas d’un doublon");
                } elseif (isset($telephonesVus[$telephone])) {
                    $r->avertissement($feuille, $n, "même téléphone qu’à la ligne {$telephonesVus[$telephone]}");
                }
                $telephonesVus[$telephone] ??= $n;
            }
            if ($p !== []) {
                continue;
            }

            $valides[] = $l + ['_matricule' => $matricule, '_telephone' => $telephone, '_second' => $second, '_email' => $email, '_naissance' => $naissance,
                '_adhesion' => $adhesion, '_sexe' => $sexe, '_statut' => $statut, '_telephone_ayant_droit' => $telephoneAyantDroit, '_solde' => $solde];
            $r->adherents++;
            $r->statuts[$statut] = ($r->statuts[$statut] ?? 0) + 1;
            $r->sansMatricule += $matricule === '' ? 1 : 0;
            if ($solde < 0) {
                $r->dettes++;
                $r->totalDettes -= $solde;
            } elseif ($solde > 0) {
                $r->avances++;
                $r->totalAvances += $solde;
            }
        }

        return [$valides, $dansLeFichier];
    }

    /**
     * @param  Collection<string, Adherent>  $site
     * @param  array<string, array{ligne: int, adhesion: ?CarbonImmutable}>  $dansLeFichier
     * @return list<array<string, mixed>>
     */
    private function verifierPersonnes(array $lignes, ?string $feuille, Collection $site, array $dansLeFichier, RapportImport $r): array
    {
        $ids = collect($lignes)->map(fn ($l) => $site->get(mb_strtoupper($l['matricule']))?->id)->filter()->unique()->values();
        $dejaDeclarees = Person::whereIn('adherent_id', $ids)->get(['adherent_id', 'last_name', 'first_names'])
            ->map(fn (Person $p) => $p->adherent_id.'|'.$this->cle(trim($p->last_name.' '.$p->first_names)))->flip();
        $valides = [];
        $vues = [];
        foreach ($lignes as $n => $l) {
            $p = [];
            $matricule = mb_strtoupper($l['matricule']);
            $adhesion = null;
            if ($matricule === '') {
                $p[] = 'matricule de l’adhérent manquant';
            } elseif (isset($dansLeFichier[$matricule])) {
                $adhesion = $dansLeFichier[$matricule]['adhesion'];
            } elseif ($site->has($matricule)) {
                $adhesion = $site[$matricule]->joined_on;
            } else {
                $p[] = "matricule {$matricule} inconnu : l’adhérent n’est ni dans le fichier des adhérents, ni sur le site";
            }
            if ($l['nom'] === '') {
                $p[] = 'nom manquant';
            }
            $lien = $this->cle($l['lien']);
            $lien = $lien === 'conjointe' ? 'conjoint' : $lien;
            if ($lien === '') {
                $p[] = 'lien manquant (conjoint, enfant ou autre)';
            } elseif (! in_array($lien, ['conjoint', 'enfant', 'autre'], true)) {
                $p[] = "lien « {$l['lien']} » inconnu (conjoint, enfant ou autre)";
            } elseif ($lien === 'autre' && $l['lien_detail'] === '') {
                $p[] = 'lien précis manquant (ex. mère)';
            }
            $naissance = $this->date($l['date_naissance'], 'date de naissance', false, $p);
            $sexe = $this->sexe($l['sexe'], $p);
            $declaration = $this->date($l['date_declaration'], 'date de déclaration', true, $p);
            if ($declaration && $adhesion && $declaration->lessThan($adhesion)) {
                $p[] = 'date de déclaration antérieure à l’adhésion ('.date_fr($adhesion).')';
            }
            foreach ($p as $message) {
                $r->erreur($feuille, $n, $message);
            }

            $nom = $this->cle($l['nom']);
            if ($nom !== '' && $matricule !== '') {
                if (isset($vues[$matricule.'|'.$nom])) {
                    $r->avertissement($feuille, $n, 'même personne qu’à la ligne '.$vues[$matricule.'|'.$nom].' : vérifiez qu’il ne s’agit pas d’un doublon');
                } elseif ($site->has($matricule) && isset($dejaDeclarees[$site[$matricule]->id.'|'.$nom])) {
                    $r->avertissement($feuille, $n, "{$l['nom']} est déjà déclaré(e) pour {$matricule} : vérifiez qu’il ne s’agit pas d’un doublon");
                }
                $vues[$matricule.'|'.$nom] ??= $n;
            }
            if ($p !== []) {
                continue;
            }

            $valides[] = $l + ['_matricule' => $matricule, '_lien' => Relation::from($lien), '_naissance' => $naissance, '_sexe' => $sexe, '_declaration' => $declaration];
            $r->personnes++;
        }

        return $valides;
    }

    private function enregistrer(array $adherents, array $personnes, string $action, string $motif): void
    {
        $aujourdhui = CarbonImmutable::today();
        Journal::avec($action, $motif, function () use ($adherents, $personnes, $aujourdhui) {
            DB::transaction(function () use ($adherents, $personnes, $aujourdhui) {
                // Les matricules repris d'abord : le compteur passe au-delà avant toute attribution.
                foreach ($adherents as $l) {
                    if ($l['_matricule'] !== '') {
                        References::reserverMatricule($l['_matricule']);
                    }
                }
                foreach ($adherents as $l) {
                    $this->creerAdherent($l, $aujourdhui);
                }
                $touches = [];
                foreach ($personnes as $l) {
                    $adherent = $touches[$l['_matricule']] ??= Adherent::where('matricule', $l['_matricule'])->firstOrFail();
                    Person::create([
                        'adherent_id' => $adherent->id, 'relation' => $l['_lien'], 'relation_detail' => $l['lien_detail'] ?: null,
                        'is_nuclear_family' => $l['_lien']->estFamilleNucleaire(), 'last_name' => $l['nom'],
                        'birth_date' => $l['_naissance'], 'sex' => $l['_sexe'], 'declared_on' => $l['_declaration'], 'at_adhesion' => false,
                        'status' => in_array($adherent->status, [StatutAdherent::Parti, StatutAdherent::Decede], true) ? StatutPersonne::Retiree : StatutPersonne::Active,
                    ]);
                }
                foreach ($touches as $adherent) {
                    $this->comptes->recalculer($adherent);
                }
            });
        });
        Journal::enregistrer($action, null, null, ['adherents' => count($adherents), 'personnes' => count($personnes)], $motif);
    }

    private function creerAdherent(array $l, CarbonImmutable $aujourdhui): void
    {
        $adhesion = $l['_adhesion'];
        $adherent = Adherent::create([
            'matricule' => $l['_matricule'] ?: References::matricule(),
            'last_name' => $l['nom'], 'first_names' => $l['prenoms'], 'birth_date' => $l['_naissance'],
            'sex' => $l['_sexe'], 'neighbourhood' => $l['quartier'] ?: null,
            'email' => $l['_email'], 'joined_on' => $adhesion,
            'status' => StatutAdherent::FraisInitialDu, 'status_since' => $adhesion,
        ]);
        $adherent->statusHistory()->create(['new_status' => StatutAdherent::FraisInitialDu->value, 'effective_on' => $adhesion, 'reason' => 'Reprise des données']);
        Phone::create(['adherent_id' => $adherent->id, 'number' => $l['_telephone'], 'kind' => 'principal', 'is_current' => true, 'confirmed_on' => $aujourdhui]);
        if ($l['_second']) {
            Phone::create(['adherent_id' => $adherent->id, 'number' => $l['_second'], 'kind' => 'second', 'is_current' => true]);
        }
        Person::create([
            'adherent_id' => $adherent->id, 'relation' => Relation::Principal, 'last_name' => $l['nom'], 'first_names' => $l['prenoms'],
            'birth_date' => $adherent->birth_date, 'sex' => $adherent->sex, 'declared_on' => $adhesion, 'at_adhesion' => true,
        ]);
        Beneficiary::create(['adherent_id' => $adherent->id, 'name' => $l['ayant_droit_nom'], 'relation' => $l['ayant_droit_lien'] ?: 'non précisé',
            'phone' => $l['_telephone_ayant_droit'], 'valid_from' => $adhesion]);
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

    // ---------- Lecture des fichiers ----------

    /** @param array<string, array<int, array<int, string>>> $feuilles */
    private function feuille(array $feuilles, string $nom): ?array
    {
        foreach ($feuilles as $titre => $lignes) {
            if ($this->cle($titre) === $this->cle($nom)) {
                return $lignes;
            }
        }

        return null;
    }

    /**
     * La première ligne non vide est l'en-tête ; les suivantes sont les données.
     *
     * @param  array<int, array<int, string>>  $feuille
     * @return array<int, array<string, string>>
     */
    private function lignesDeFeuille(array $feuille, array $colonnes, string $nom, RapportImport $r): array
    {
        if ($feuille === []) {
            return [];
        }
        $numeroEntete = array_key_first($feuille);
        $index = $this->entete($feuille[$numeroEntete], $colonnes, $nom, $r);
        if ($index === null) {
            return [];
        }
        $lignes = [];
        foreach ($feuille as $n => $cellules) {
            if ($n > $numeroEntete && ($l = $this->ligne($cellules, $colonnes, $index)) !== null) {
                $lignes[$n] = $l;
            }
        }
        if (count($lignes) > self::MAX_LIGNES) {
            $r->erreur($nom, null, 'trop de lignes ('.nombre(count($lignes)).') : '.nombre(self::MAX_LIGNES).' au plus par import ; découpez le fichier en plusieurs classeurs');

            return [];
        }

        return $lignes;
    }

    /** @return array<int, array<string, string>> */
    private function lireCsv(string $fichier, array $colonnes, RapportImport $r): array
    {
        if (! is_readable($fichier)) {
            $r->erreur(null, null, "Fichier introuvable : {$fichier}");

            return [];
        }
        $f = fopen($fichier, 'r');
        $lignes = [];
        $index = null;
        $n = 0;
        while (($valeurs = fgetcsv($f, 0, ';')) !== false) {
            $n++;
            $valeurs = array_map(fn ($v) => (string) $v, $valeurs);
            if (implode('', $valeurs) === '') {
                continue;
            }
            if ($index === null) {
                $index = $this->entete($valeurs, $colonnes, null, $r);
                if ($index === null) {
                    break;
                }
            } elseif (($l = $this->ligne($valeurs, $colonnes, $index)) !== null) {
                $lignes[$n] = $l;
            }
        }
        fclose($f);
        if ($index === null && $r->erreurs === []) {
            $r->erreur(null, null, 'Fichier vide.');
        }

        return $lignes;
    }

    /**
     * Reconnaît les colonnes par leur clé (CSV) ou leur libellé (modèle Excel), sans tenir compte des
     * majuscules, accents, astérisques ni parenthèses. Les colonnes inconnues sont ignorées.
     *
     * @param  array<int, string>  $entete
     * @return array<string, int>|null clé => n° de colonne, ou null s'il manque une colonne obligatoire
     */
    private function entete(array $entete, array $colonnes, ?string $feuille, RapportImport $r): ?array
    {
        $index = [];
        foreach ($entete as $i => $texte) {
            $k = $this->cle($texte);
            $cle = collect($colonnes)->keys()->first(fn ($c) => $k === $c || $k === $this->cle($colonnes[$c]['libelle']));
            if ($cle === null) {
                if ($k !== '') {
                    $r->avertissement($feuille, null, 'colonne « '.trim($texte).' » ignorée : elle ne fait pas partie du modèle');
                }

                continue;
            }
            $index[$cle] ??= $i;
        }
        $manquantes = array_filter(array_keys($colonnes), fn ($c) => $colonnes[$c]['obligatoire'] && ! isset($index[$c]));
        if ($manquantes !== []) {
            $r->erreur($feuille, null, 'colonne'.(count($manquantes) > 1 ? 's' : '').' obligatoire'.(count($manquantes) > 1 ? 's' : '').' absente'.(count($manquantes) > 1 ? 's' : '')
                .' de la ligne d’en-tête : '.implode(', ', array_map(fn ($c) => '« '.$colonnes[$c]['libelle'].' »', $manquantes)));

            return null;
        }

        return $index;
    }

    /** @return array<string, string>|null la ligne, ou null si elle est vide */
    private function ligne(array $cellules, array $colonnes, array $index): ?array
    {
        $l = [];
        foreach (array_keys($colonnes) as $cle) {
            $valeur = isset($index[$cle]) ? (string) ($cellules[$index[$cle]] ?? '') : '';
            $l[$cle] = trim((string) preg_replace('/\s+/u', ' ', $valeur));
        }

        return implode('', $l) === '' ? null : $l;
    }

    // ---------- Valeurs des cellules ----------

    /** Clé de comparaison : minuscules sans accents, sans astérisque ni parenthèses, « _ » entre les mots. */
    private function cle(string $texte): string
    {
        $t = mb_strtolower(Str::ascii(str_replace("\u{FEFF}", '', $texte)));
        $t = (string) preg_replace('/\([^)]*\)|\*/', '', $t);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $t), '_');
    }

    private function telephone(string $saisie, string $libelle, bool $obligatoire, array &$p): ?string
    {
        if ($saisie === '') {
            if ($obligatoire) {
                $p[] = "{$libelle} manquant";
            }

            return null;
        }
        $numero = Telephone::normaliser($saisie);
        if ($numero === null) {
            $p[] = "{$libelle} « {$saisie} » non valable (ex. 07 00 00 00 42)";

            return null;
        }
        // En Côte d'Ivoire, un numéro national commence par 0 : sans lui, Excel l'a sans doute
        // enlevé (cellule au format nombre). Le deviner serait risqué : on le signale.
        $chiffres = (string) preg_replace('/[\s.\-\/()]/u', '', $saisie);
        if (config('mcsd.indicatif') === '+225' && ctype_digit($chiffres) && ! str_starts_with($chiffres, '0')) {
            $p[] = "{$libelle} « {$saisie} » sans le 0 du début (Excel l’enlève quand la cellule est au format nombre) : écrivez 07 00 00 00 42 ou +225 07 00 00 00 42";

            return null;
        }

        return $numero;
    }

    private function email(string $saisie, array &$p): ?string
    {
        if ($saisie === '') {
            return null;
        }
        $email = mb_strtolower($saisie);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $p[] = "e-mail « {$saisie} » non valable";

            return null;
        }

        return $email;
    }

    private function date(string $saisie, string $libelle, bool $obligatoire, array &$p): ?CarbonImmutable
    {
        if ($saisie === '') {
            if ($obligatoire) {
                $p[] = "{$libelle} manquante";
            }

            return null;
        }
        $date = self::lireDate($saisie);
        if ($date === null || $date->year < 1900) {
            $p[] = "{$libelle} « {$saisie} » non valable (jj/mm/aaaa attendu)";

            return null;
        }
        if ($date->greaterThan(CarbonImmutable::today())) {
            $p[] = "{$libelle} dans le futur ({$saisie})";

            return null;
        }

        return $date;
    }

    /** jj/mm/aaaa (ou j/m/aaaa, jj.mm.aaaa, jj-mm-aaaa) et aaaa-mm-jj ; null si la date n'existe pas. */
    public static function lireDate(string $texte): ?CarbonImmutable
    {
        $texte = trim($texte);
        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $texte, $m)) {
            [$jour, $mois, $annee] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texte, $m)) {
            [$annee, $mois, $jour] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mois, $jour, $annee) ? CarbonImmutable::create($annee, $mois, $jour) : null;
    }

    private function sexe(string $saisie, array &$p): ?string
    {
        $sexe = match ($this->cle($saisie)) {
            '' => null,
            'f', 'femme', 'feminin' => 'F',
            'm', 'h', 'homme', 'masculin' => 'M',
            default => false,
        };
        if ($sexe === false) {
            $p[] = "sexe « {$saisie} » inconnu (F ou M)";

            return null;
        }

        return $sexe;
    }

    private function statut(string $saisie, array &$p): string
    {
        $cle = $this->cle($saisie);
        $statut = match ($cle) {
            '' => 'actif',
            'decedee' => 'decede',
            default => $cle,
        };
        if (! in_array($statut, self::STATUTS, true)) {
            $p[] = "statut « {$saisie} » inconnu (actif, suspendu, parti ou décédé)";

            return 'actif';
        }

        return $statut;
    }

    /** Montant entier en francs : « -3000 », « -3 000 F », « 2 000 FCFA ». Jamais de décimales. */
    private function montant(string $saisie, array &$p): int
    {
        $brut = str_replace(["\u{2212}", ' ', "\u{00A0}", "\u{202F}"], ['-', '', '', ''], $saisie);
        $brut = (string) preg_replace('/(F|FCFA)$/i', '', $brut);
        if ($brut === '') {
            return 0;
        }
        if (! preg_match('/^[+-]?\d{1,12}$/', $brut)) {
            $p[] = "solde d’ouverture « {$saisie} » non valable : un nombre entier de francs, négatif pour une dette (ex. -3000)";

            return 0;
        }

        return (int) $brut;
    }
}
