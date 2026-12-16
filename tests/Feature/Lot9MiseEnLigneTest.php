<?php

namespace Tests\Feature;

use App\Enums\StatutAdherent;
use App\Models\Adherent;
use App\Models\AuditLog;
use App\Services\CompteService;
use App\Services\SauvegardeService;
use App\Support\References;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Lot 9 — Mise en ligne : sauvegarde et restauration, reprise des données. */
class Lot9MiseEnLigneTest extends TestCase
{
    private function vider(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (array_reverse(SauvegardeService::TABLES) as $table) {
            DB::table($table)->delete();
        }
        Schema::enableForeignKeyConstraints();
    }

    public function test_restauration_d_une_sauvegarde_sur_une_base_vide(): void
    {
        Storage::fake('local');
        $a = $this->adherentActif('2025-01-10');
        app(\App\Services\AppelService::class)->lancer($this->decesFictif('2026-12-02'), 1000, $this->gestionnaire());
        $this->payer($a, 2500, '2026-12-05');
        $avant = ['solde' => app(CompteService::class)->situation($a)->solde, 'lignes' => collect(SauvegardeService::TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all()];

        $this->artisan('mcsd:sauvegarder')->assertExitCode(0);
        $fichier = app(SauvegardeService::class)->liste()->first()['nom'];
        $this->vider();
        $this->assertSame(0, Adherent::count());

        $this->artisan('mcsd:restaurer', ['fichier' => $fichier])->assertExitCode(0);

        $this->assertSame($avant['lignes'], collect(SauvegardeService::TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all());
        $this->assertSame($avant['solde'], app(CompteService::class)->situation(Adherent::findOrFail($a->id))->solde);
        $this->assertSame($a->matricule, Adherent::findOrFail($a->id)->matricule);
    }

    public function test_la_restauration_refuse_une_base_non_vide(): void
    {
        Storage::fake('local');
        $this->adhesion('2025-01-10');
        $nom = app(SauvegardeService::class)->sauvegarder();

        $this->expectException(RuntimeException::class);
        app(SauvegardeService::class)->restaurer($nom);
    }

    public function test_telechargement_par_l_administrateur_seulement_et_journalise(): void
    {
        Storage::fake('local');
        $nom = app(SauvegardeService::class)->sauvegarder();

        $this->enGestion();
        $this->get(route('gestion.sauvegardes.telecharger', $nom))->assertForbidden();
        $this->enGestion($this->admin());
        $this->get('/gestion/parametres')->assertSee('Sauvegardes')->assertSee('Télécharger');
        $this->get(route('gestion.sauvegardes.telecharger', $nom))->assertOk();
        $this->get(route('gestion.sauvegardes.telecharger', '..%2F.env'))->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'sauvegarde.telechargee')->count());
    }

    public function test_conservation_30_jours(): void
    {
        Storage::fake('local');
        app(SauvegardeService::class)->sauvegarder();
        $this->travel(31)->days();
        app(SauvegardeService::class)->sauvegarder();

        $this->assertSame(1, app(SauvegardeService::class)->purger());
        $this->assertCount(1, app(SauvegardeService::class)->liste());
    }

    public function test_reprise_des_donnees_essai_avec_erreurs_puis_import(): void
    {
        $this->le('2026-12-14');
        $dossier = sys_get_temp_dir().'/import-'.uniqid();
        mkdir($dossier);
        $entete = 'matricule;nom;prenoms;date_naissance;sexe;telephone;second_telephone;email;quartier;date_adhesion;statut;ayant_droit_nom;ayant_droit_lien;ayant_droit_telephone;solde_ouverture';
        file_put_contents("{$dossier}/mauvais.csv", "\u{FEFF}{$entete}\nMCSD-0042;Adhérent;fictif A;14/03/1970;M;12;;;[Quartier];10/01/2019;actif;Personne B;frère;;0\n");
        file_put_contents("{$dossier}/adherents.csv", "{$entete}\n"
            ."MCSD-0042;Adhérent;fictif A;14/03/1970;M;07 00 00 00 42;;a@exemple.com;[Quartier];10/01/2019;actif;Personne B;frère;;-3000\n"
            .";Adhérent;fictif B;1975-05-02;F;0500000043;;;[Quartier];2020-03-01;suspendu;Personne C;sœur;;2000\n");
        file_put_contents("{$dossier}/personnes.csv", "matricule;nom;lien;lien_detail;date_naissance;sexe;date_declaration\n"
            ."MCSD-0042;Enfant fictif A1;enfant;;03/09/2012;M;10/01/2019\nMCSD-0042;Mère fictive;autre;Mère;;;15/06/2021\n");

        $this->artisan('mcsd:importer', ['type' => 'adherents', 'fichier' => "{$dossier}/mauvais.csv"])
            ->expectsOutputToContain('Ligne 2 : téléphone « 12 » non valable (ex. 07 00 00 00 42).')->assertExitCode(1);
        $this->artisan('mcsd:importer', ['type' => 'adherents', 'fichier' => "{$dossier}/adherents.csv", '--essai' => true])->assertExitCode(0);
        $this->assertSame(0, Adherent::count());

        $this->artisan('mcsd:importer', ['type' => 'adherents', 'fichier' => "{$dossier}/adherents.csv"])->assertExitCode(0);
        $this->artisan('mcsd:importer', ['type' => 'personnes', 'fichier' => "{$dossier}/personnes.csv"])->assertExitCode(0);

        $a = Adherent::where('matricule', 'MCSD-0042')->firstOrFail();
        $this->assertSame(StatutAdherent::Actif, $a->status);
        $this->assertCount(3, $a->activePersons);
        $this->assertSame(3000, app(CompteService::class)->situation($a)->arrieres + app(CompteService::class)->situation($a)->contributionEnCours);
        $this->assertSame('MCSD-0042', $a->user->login);
        $b = Adherent::where('first_names', 'fictif B')->firstOrFail();
        $this->assertSame('MCSD-0043', $b->matricule, 'le compteur passe après le matricule repris');
        $this->assertSame(StatutAdherent::Suspendu, $b->status);
        $this->assertSame(2000, app(CompteService::class)->situation($b)->avance);
        $this->assertSame('MCSD-0044', References::matricule());
    }
}
