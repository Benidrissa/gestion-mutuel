<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdherent;
use App\Enums\StatutPersonne;
use App\Models\Adherent;
use App\Models\AuditLog;
use App\Services\CompteService;
use App\Services\ImportService;
use App\Support\Xlsx\Ecrivain;
use App\Support\Xlsx\Lecteur;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Reprise des données (P22) par classeur Excel, écran du gestionnaire : modèle à télécharger,
 * vérification du fichier sans rien enregistrer, puis import confirmé.
 */
class RepriseDonneesTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../fixtures/reprise-classeur.xlsx';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->le('2026-12-14');
    }

    /** Gestionnaire et administrateur (décision du porteur du projet, 16/12/2026) ; pas la consultation. */
    public function test_le_gestionnaire_et_l_administrateur_accedent_a_la_reprise(): void
    {
        foreach ([Role::Gestionnaire, Role::Admin] as $role) {
            $this->enGestion($this->compteGestion($role));
            $this->get(route('gestion.reprise.index'))->assertOk()->assertSee('Télécharger le modèle Excel');
            $this->get(route('gestion.reprise.modele'))->assertOk();
            $this->get(route('gestion.adherents.index'))->assertSee('Reprise des données</a>', false)->assertSee('Importer (Excel)');
        }

        $this->enGestion($this->compteGestion(Role::Consultation));
        $this->get(route('gestion.reprise.index'))->assertForbidden();
        $this->get(route('gestion.reprise.modele'))->assertForbidden();
        $this->post(route('gestion.reprise.verifier'), ['fichier' => $this->upload()])->assertForbidden();
        $this->post(route('gestion.reprise.importer'), ['empreinte' => 'x'])->assertForbidden();
        $this->post(route('gestion.reprise.annuler'))->assertForbidden();
        $this->get(route('gestion.adherents.index'))->assertDontSee('Reprise des données</a>', false)->assertDontSee('Importer (Excel)');
        $this->assertSame([], Storage::disk('local')->allFiles(), 'aucun fichier déposé');

        $adherent = $this->adherentActif();
        $this->actingAs($adherent->user)->get(route('gestion.reprise.index'))->assertForbidden();
    }

    public function test_le_modele_excel_reprend_les_colonnes_de_l_import(): void
    {
        $this->enGestion($this->gestionnaire());
        $reponse = $this->get(route('gestion.reprise.modele'))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition', 'attachment; filename="modele-reprise-mcsd.xlsx"');
        $chemin = tempnam(sys_get_temp_dir(), 'modele');
        file_put_contents($chemin, $reponse->getContent());
        $feuilles = Lecteur::lire($chemin);

        $this->assertSame(['Lisez-moi', 'Adhérents', 'Personnes'], array_keys($feuilles));
        $attendu = fn (array $colonnes) => array_values(array_map(fn ($c) => $c['libelle'].($c['obligatoire'] ? ' *' : ''), $colonnes));
        $this->assertSame([1 => $attendu(ImportService::ADHERENTS)], $feuilles['Adhérents'], 'en-tête seul : aucun exemple à importer par erreur');
        $this->assertSame([1 => $attendu(ImportService::PERSONNES)], $feuilles['Personnes']);
        $lisezMoi = collect($feuilles['Lisez-moi'])->flatten()->implode("\n");
        $this->assertStringContainsString('Les frais initiaux des adhérents repris sont considérés comme payés.', $lisezMoi);
        $this->assertStringContainsString('Ce que l’adhérent doit, en négatif (-3000)', $lisezMoi);

        // Colonnes au format texte (Excel garde le 0 des numéros), listes déroulantes et aide à la saisie.
        $zip = new \ZipArchive;
        $zip->open($chemin);
        $adherents = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        unlink($chemin);
        $this->assertStringContainsString('<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>', $adherents);
        $this->assertStringContainsString('<col min="6" max="6" width="15" customWidth="1" style="'.Ecrivain::TEXTE.'"/>', $adherents);
        $this->assertStringContainsString('sqref="K2:K2001"><formula1>"actif,suspendu,parti,décédé"</formula1>', $adherents);
        $this->assertStringContainsString('promptTitle="Téléphone"', $adherents);
    }

    public function test_le_modele_versionne_dans_docs_est_a_jour(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'modele');
        $this->artisan('mcsd:modele-reprise', ['fichier' => $chemin])->assertExitCode(0);

        $this->assertEquals(Lecteur::lire($chemin), Lecteur::lire(base_path('docs/modele-reprise-mcsd.xlsx')),
            'Modèle de docs/ périmé : scripts/dev php artisan mcsd:modele-reprise');
        unlink($chemin);
    }

    /** Le modèle rempli dans un tableur (fichier enregistré par openpyxl : vraies cellules date, montants en nombre). */
    public function test_parcours_complet_verification_puis_import(): void
    {
        $gestionnaire = $this->enGestion($this->gestionnaire());

        $this->post(route('gestion.reprise.verifier'), ['fichier' => $this->upload()])
            ->assertRedirect(route('gestion.reprise.index').'#verification');
        $this->assertCount(1, Storage::disk('local')->files(ImportService::DOSSIER));
        $this->assertSame(0, Adherent::count(), 'rien n’est enregistré à la vérification');

        $page = $this->get(route('gestion.reprise.index'))->assertOk()
            ->assertSee('Le fichier est correct.')
            ->assertSee('reprise.xlsx')
            ->assertSee('Actif : 1 · Suspendu : 1 · Décédé : 1')
            ->assertSee('2 repris du fichier · 1 attribué par le site')
            ->assertSee(fcfa(3000).' en tout')
            ->assertSee(fcfa(2000).' en tout')
            ->assertSee('Importer 3 adhérents et 3 personnes déclarées');
        preg_match('/name="empreinte" value="([0-9a-f]{64})"/', $page->getContent(), $m);

        $this->post(route('gestion.reprise.importer'), ['empreinte' => $m[1]])
            ->assertRedirect(route('gestion.adherents.index'))
            ->assertSessionHas('ok', fn ($t) => str_starts_with($t, 'Import terminé : 3 adhérents et 3 personnes déclarées.'));

        $a = Adherent::where('matricule', 'MCSD-0042')->firstOrFail();
        $this->assertSame(StatutAdherent::Actif, $a->status);
        $this->assertSame('1970-03-14', $a->birth_date->toDateString(), 'cellule date d’Excel');
        $this->assertSame('2019-01-10', $a->joined_on->toDateString());
        $this->assertSame('a.fictif@exemple.com', $a->email);
        $this->assertSame('+2250700000042', $a->telephonePrincipal()->number);
        $this->assertSame('+2250500000011', $a->currentBeneficiary->phone);
        $this->assertCount(3, $a->activePersons, 'adhérent, enfant et mère');
        $situation = app(CompteService::class)->situation($a);
        $this->assertSame(3000, $situation->arrieres + $situation->contributionEnCours);

        $b = Adherent::where('first_names', 'fictif B')->firstOrFail();
        $this->assertSame('MCSD-0051', $b->matricule, 'attribué après les matricules repris (MCSD-0050)');
        $this->assertSame(StatutAdherent::Suspendu, $b->status);
        $this->assertSame('1975-05-02', $b->birth_date->toDateString());
        $this->assertSame(2000, app(CompteService::class)->situation($b)->avance);

        $c = Adherent::where('matricule', 'MCSD-0050')->firstOrFail();
        $this->assertSame(StatutAdherent::Decede, $c->status);
        $this->assertFalse($c->user->is_active);
        $this->assertSame(StatutPersonne::Retiree, $this->personne($c, 'Conjoint fictif C')->status);
        $this->assertCount(2, $c->currentPhones);

        $journal = AuditLog::where('action', 'import.classeur')->sole();
        $this->assertSame($gestionnaire->id, $journal->user_id);
        $this->assertSame(['adherents' => 3, 'personnes' => 3], $journal->new_values);
        $this->assertSame('Reprise des données (reprise.xlsx)', $journal->reason);
        $this->assertTrue(AuditLog::where('action', 'adherent.created')->where('user_id', $gestionnaire->id)->exists(), 'chaque création est journalisée');
        $this->get(route('gestion.accueil'))->assertSee('Reprise des données : 3 adhérents et 3 personnes');

        $this->assertSame([], Storage::disk('local')->allFiles(), 'fichier supprimé après l’import');
        $this->post(route('gestion.reprise.importer'), ['empreinte' => $m[1]])
            ->assertRedirect(route('gestion.reprise.index'))->assertSessionHas('erreur');
        $this->assertSame(3, Adherent::count(), 'un second envoi n’importe rien');
    }

    public function test_l_administrateur_importe_le_classeur(): void
    {
        $admin = $this->enGestion($this->admin());

        $this->post(route('gestion.reprise.verifier'), ['fichier' => $this->upload()])
            ->assertRedirect(route('gestion.reprise.index').'#verification');
        $page = $this->get(route('gestion.reprise.index'))->assertOk()->assertSee('Importer 3 adhérents et 3 personnes déclarées');
        preg_match('/name="empreinte" value="([0-9a-f]{64})"/', $page->getContent(), $m);

        $this->post(route('gestion.reprise.importer'), ['empreinte' => $m[1]])
            ->assertRedirect(route('gestion.adherents.index'))
            ->assertSessionHas('ok', fn ($t) => str_starts_with($t, 'Import terminé : 3 adhérents et 3 personnes déclarées.'));

        $this->assertSame(3, Adherent::count());
        $this->assertSame($admin->id, AuditLog::where('action', 'import.classeur')->sole()->user_id);
        $this->get(route('gestion.adherents.index'))->assertOk()->assertSee('MCSD-0042');
        $this->assertSame([], Storage::disk('local')->allFiles(), 'fichier supprimé après l’import');
    }

    public function test_un_classeur_avec_des_erreurs_n_importe_rien(): void
    {
        $this->enGestion($this->gestionnaire());
        $fichier = $this->classeur(
            [
                ['MCSD-0042', 'Adhérent', 'fictif A', '', '', 708091011, '', '', '', '10/01/2019', '', 'Personne B', '', '', ''],
                ['MCSD-0042', 'Adhérent', 'fictif B', '31/02/1980', 'X', '07 00 00 00 43', '', 'pas-un-email', '', '01/01/2030', 'radié', '', '', '', '1500,50'],
                ['MCSD-42', '', '', '', '', '', '', '', '', '', '', 'Personne D', '', '', ''],
            ],
            [
                ['MCSD-0099', 'Personne fictive', 'enfant', '', '', '', '10/01/2019'],
                ['MCSD-0042', 'Personne fictive', 'autre', '', '', '', '01/01/2018'],
            ],
        );

        $this->post(route('gestion.reprise.verifier'), ['fichier' => $fichier])->assertRedirect();
        $page = $this->get(route('gestion.reprise.index'))->assertOk()
            ->assertDontSee('Le fichier est correct.')
            ->assertDontSee('name="empreinte"', false);
        foreach ([
            'Téléphone « 708091011 » sans le 0 du début',
            'Matricule MCSD-0042 déjà utilisé à la ligne 2',
            'Date de naissance « 31/02/1980 » non valable (jj/mm/aaaa attendu)',
            'Sexe « X » inconnu (F ou M)',
            'E-mail « pas-un-email » non valable',
            'Date d’adhésion dans le futur (01/01/2030)',
            'Statut « radié » inconnu (actif, suspendu, parti ou décédé)',
            'Nom de l’ayant droit manquant',
            'Solde d’ouverture « 1500,50 » non valable',
            'Matricule « MCSD-42 » à la forme MCSD-0042 attendu',
            'Nom manquant', 'Téléphone manquant', 'Date d’adhésion manquante',
            'Matricule MCSD-0099 inconnu',
            'Lien précis manquant (ex. mère)',
            'Date de déclaration antérieure à l’adhésion (10/01/2019)',
        ] as $erreur) {
            $page->assertSee($erreur);
        }
        $page->assertSee('erreurs : rien ne peut être importé');

        $empreinte = session('reprise')['empreinte'];
        $this->post(route('gestion.reprise.importer'), ['empreinte' => $empreinte])->assertSessionHas('erreur');
        $this->assertSame(0, Adherent::count());

        $this->post(route('gestion.reprise.annuler'))->assertRedirect(route('gestion.reprise.index'));
        $this->assertSame([], Storage::disk('local')->allFiles(), 'fichier retiré');
        $this->get(route('gestion.reprise.index'))->assertDontSee('Vérifier le résumé, puis importer');
    }

    public function test_doublons_possibles_signales_sans_bloquer(): void
    {
        $existant = $this->adhesion('2025-01-10');
        $this->le('2026-12-14');
        $this->enGestion($this->gestionnaire());
        $fichier = $this->classeur(
            [
                ['', 'Adhérent', 'fictif doublon', '', '', $existant->telephonePrincipal()->number, '', '', '', '10/01/2019', '', 'Personne B', '', '', ''],
                ['', 'Adhérent', 'fictif E', '', '', '07 11 22 33 44', '', '', '', '10/01/2019', '', 'Personne B', '', '', ''],
                ['', 'Adhérent', 'fictif F', '', '', '0711223344', '', '', '', '10/01/2019', '', 'Personne B', '', '', ''],
            ],
            [['MCSD-0001', 'Enfant fictif 1', 'enfant', '', '', '', '15/03/2025']],
            ['Remarques'],
        );

        $this->post(route('gestion.reprise.verifier'), ['fichier' => $fichier]);
        $this->get(route('gestion.reprise.index'))->assertOk()
            ->assertSee('Le fichier est correct.')
            ->assertSee('Téléphone déjà enregistré pour MCSD-0001')
            ->assertSee('Même téléphone qu’à la ligne 3')
            ->assertSee('Enfant fictif 1 est déjà déclaré(e) pour MCSD-0001')
            ->assertSee('Colonne « Remarques » ignorée')
            ->assertSee('Importer 3 adhérents et 1 personne déclarée');
    }

    public function test_un_fichier_qui_n_est_pas_un_classeur_est_refuse(): void
    {
        $this->enGestion($this->gestionnaire());
        $this->post(route('gestion.reprise.verifier'), ['fichier' => UploadedFile::fake()->createWithContent('adherents.csv', "matricule;nom\n")])
            ->assertSessionHasErrors(['fichier' => 'Le fichier doit être un classeur Excel (.xlsx) : dans Excel, « Enregistrer sous » puis « Classeur Excel ».']);
        $this->post(route('gestion.reprise.verifier'))->assertSessionHasErrors('fichier');

        $this->post(route('gestion.reprise.verifier'), ['fichier' => UploadedFile::fake()->createWithContent('faux.xlsx', "matricule;nom\n")]);
        $this->get(route('gestion.reprise.index'))->assertOk()->assertSee('Ce fichier n’est pas un classeur Excel lisible')->assertDontSee('name="empreinte"', false);
    }

    public function test_rien_n_est_importe_si_les_donnees_ont_change_depuis_la_verification(): void
    {
        $this->enGestion($this->gestionnaire());
        $this->post(route('gestion.reprise.verifier'), ['fichier' => $this->upload()]);
        $empreinte = session('reprise')['empreinte'];

        $this->post(route('gestion.reprise.importer'), ['empreinte' => str_repeat('0', 64)])->assertSessionHas('erreur');
        $this->assertSame(0, Adherent::count(), 'empreinte d’un autre fichier');

        app(ImportService::class)->adherents($this->csv("MCSD-0042;Adhérent;fictif Z;;;0700009999;;;;10/01/2019;actif;Personne B;;;0\n"));
        $this->post(route('gestion.reprise.importer'), ['empreinte' => $empreinte])
            ->assertRedirect(route('gestion.reprise.index').'#verification')
            ->assertSessionHas('erreur', fn ($t) => str_starts_with($t, 'Rien n’a été importé'));
        $this->assertSame(1, Adherent::count());
        $this->get(route('gestion.reprise.index'))->assertSee('Matricule MCSD-0042 déjà présent sur le site');
    }

    public function test_ligne_de_commande_et_purge_des_fichiers_abandonnes(): void
    {
        $this->artisan('mcsd:importer', ['type' => 'classeur', 'fichier' => self::FIXTURE, '--essai' => true])
            ->expectsOutput('Fichier correct : 3 adhérents et 3 personnes déclarées prêts à importer.')->assertExitCode(0);
        $this->assertSame(0, Adherent::count());

        Storage::disk('local')->put(ImportService::DOSSIER.'/abandonne.xlsx', 'x');
        touch(Storage::disk('local')->path(ImportService::DOSSIER.'/abandonne.xlsx'), now()->getTimestamp());
        clearstatcache();
        $this->assertSame(0, app(ImportService::class)->purger(now()->addHours(23)->toImmutable()));
        $this->assertSame(1, app(ImportService::class)->purger(now()->addHours(25)->toImmutable()));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function upload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('reprise.xlsx', file_get_contents(self::FIXTURE));
    }

    /** Classeur du modèle avec les lignes données (cellule entière = nombre, comme une cellule Excel au format nombre). */
    private function classeur(array $adherents, array $personnes, array $colonnesEnPlus = []): UploadedFile
    {
        $entete = fn (array $colonnes) => array_values(array_map(fn ($c) => $c['libelle'], $colonnes));
        $chemin = tempnam(sys_get_temp_dir(), 'reprise');
        (new Ecrivain)
            ->feuille('Adhérents', [], [[...$entete(ImportService::ADHERENTS), ...$colonnesEnPlus], ...$adherents])
            ->feuille('Personnes', [], [$entete(ImportService::PERSONNES), ...$personnes])
            ->enregistrer($chemin);
        $contenu = file_get_contents($chemin);
        unlink($chemin);

        return UploadedFile::fake()->createWithContent('reprise.xlsx', $contenu);
    }

    private function csv(string $lignes): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'reprise').'.csv';
        file_put_contents($chemin, implode(';', array_keys(ImportService::ADHERENTS))."\n".$lignes);

        return $chemin;
    }
}
