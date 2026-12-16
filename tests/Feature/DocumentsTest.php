<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\VisibiliteDocument;
use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Documents à télécharger (statuts, règlement intérieur…) : l'administrateur les dépose et
 * choisit qui peut les télécharger (tout le monde, les adhérents connectés, personne).
 */
class DocumentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function deposer(string $titre, VisibiliteDocument $visibilite, ?UploadedFile $fichier = null): Document
    {
        $this->post('/gestion/documents', [
            'title' => $titre,
            'description' => 'Document fictif pour les tests.',
            'visibility' => $visibilite->value,
            'fichier' => $fichier ?? UploadedFile::fake()->createWithContent('statuts.pdf', "%PDF-1.4\n% document fictif\n"),
        ])->assertSessionHasNoErrors()->assertRedirect(route('gestion.documents.index'));

        return Document::where('title', $titre)->firstOrFail();
    }

    public function test_l_administrateur_met_en_ligne_un_document_public_telechargeable_sans_compte(): void
    {
        $admin = $this->enGestion($this->admin());
        $this->get('/gestion/documents')->assertOk()->assertSee('Aucun document pour le moment');

        $document = $this->deposer('Statuts de la mutuelle', VisibiliteDocument::Public);

        $this->assertStringStartsWith('documents/', $document->file_path);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertSame('pdf', $document->file_extension);
        $this->assertSame($admin->id, $document->created_by);
        $this->assertDatabaseHas('audit_log', ['action' => 'document.ajoute', 'subject_type' => 'document', 'subject_id' => $document->id, 'user_id' => $admin->id]);
        $this->get('/gestion/documents')->assertSee('Statuts de la mutuelle')->assertSee('Site public')->assertSee('statuts.pdf');
        $this->get('/gestion/journal')->assertSee('Document mis en ligne : Statuts de la mutuelle');

        $this->post('/deconnexion');
        $this->get('/')->assertOk()
            ->assertSee('Documents de la mutuelle')
            ->assertSee('Statuts de la mutuelle')
            ->assertSee('#documents">Documents</a>', false)
            ->assertSee(route('documents.telecharger', $document));
        $reponse = $this->get(route('documents.telecharger', $document))->assertOk();
        $this->assertStringContainsString('attachment; filename=statuts-de-la-mutuelle.pdf', $reponse->headers->get('Content-Disposition'));
    }

    public function test_sans_document_public_le_site_n_affiche_ni_la_section_ni_le_lien(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Documents de la mutuelle')->assertDontSee('#documents', false);
    }

    public function test_un_document_reserve_aux_adherents_n_est_visible_que_dans_leur_espace(): void
    {
        $adherent = $this->adherentActif('2025-01-10');
        $this->enGestion($this->admin());
        $public = $this->deposer('Statuts de la mutuelle', VisibiliteDocument::Public);
        $reserve = $this->deposer('Procès-verbal de l’assemblée générale 2026', VisibiliteDocument::Adherents);
        $this->post('/deconnexion');

        // Visiteur : ni sur la page, ni par l'adresse, publique ou de l'espace.
        $this->get('/')->assertSee('Statuts de la mutuelle')->assertDontSee('Procès-verbal');
        $this->get(route('documents.telecharger', $reserve))->assertNotFound();
        $this->get(route('espace.documents.telecharger', $reserve))->assertRedirect(route('connexion'));

        // Adhérent connecté : les deux, depuis son tableau de bord.
        $this->actingAs($adherent->user);
        $this->get('/espace')->assertOk()
            ->assertSee('Documents de la mutuelle')
            ->assertSee('Statuts de la mutuelle')
            ->assertSee('Procès-verbal de l’assemblée générale 2026')
            ->assertSee('réservé aux adhérents');
        $this->get(route('espace.documents.telecharger', $reserve))->assertOk()->assertDownload('proces-verbal-de-lassemblee-generale-2026.pdf');
        $this->get(route('espace.documents.telecharger', $public))->assertOk();
        // Un adhérent n'a pas accès à l'écran de gestion des documents.
        $this->get('/gestion/documents')->assertForbidden();
    }

    public function test_retirer_un_document_le_rend_introuvable_partout_sauf_pour_l_administrateur(): void
    {
        $adherent = $this->adherentActif('2025-01-10');
        $admin = $this->enGestion($this->admin());
        $document = $this->deposer('Règlement intérieur', VisibiliteDocument::Public);

        $this->get(route('gestion.documents.edit', $document))->assertOk()->assertSee('Règlement intérieur');
        $this->put(route('gestion.documents.update', $document), ['title' => 'Règlement intérieur', 'visibility' => 'retire'])
            ->assertSessionHasNoErrors()->assertSessionHas('ok');

        $this->assertSame(VisibiliteDocument::Retire, $document->fresh()->visibility);
        $journal = AuditLog::where('action', 'document.modifie')->sole();
        $this->assertSame('public', $journal->old_values['visibilite']);
        $this->assertSame('retire', $journal->new_values['visibilite']);
        $this->assertSame($admin->id, $journal->user_id);
        $this->get('/gestion/documents')->assertSee('Règlement intérieur')->assertSee('Retiré');
        $this->get(route('gestion.documents.fichier', $document))->assertOk();

        $this->post('/deconnexion');
        $this->get('/')->assertDontSee('Règlement intérieur');
        $this->get(route('documents.telecharger', $document))->assertNotFound();
        $this->actingAs($adherent->user);
        $this->get('/espace')->assertDontSee('Règlement intérieur');
        $this->get(route('espace.documents.telecharger', $document))->assertNotFound();
    }

    public function test_remplacer_le_fichier_garde_l_ancien_sur_le_serveur(): void
    {
        $this->enGestion($this->admin());
        $document = $this->deposer('Statuts', VisibiliteDocument::Public);
        $ancien = $document->file_path;

        $this->put(route('gestion.documents.update', $document), [
            'title' => 'Statuts (version 2027)', 'visibility' => 'public',
            // En-tête JPEG minimal (pas d'extension GD dans le conteneur de test).
            'fichier' => UploadedFile::fake()->createWithContent('statuts-scan.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9"),
        ])->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertNotSame($ancien, $document->file_path);
        $this->assertSame('jpg', $document->file_extension);
        Storage::disk('local')->assertExists([$ancien, $document->file_path]);
        $this->assertSame($ancien, AuditLog::where('action', 'document.modifie')->sole()->old_values['fichier']);
        $this->get(route('documents.telecharger', $document))->assertDownload('statuts-version-2027.jpg');

        // Sans nouveau fichier, le fichier ne change pas.
        $this->put(route('gestion.documents.update', $document), ['title' => 'Statuts (version 2027)', 'description' => 'Adoptés en assemblée générale.', 'visibility' => 'adherents'])->assertSessionHasNoErrors();
        $this->assertSame($document->file_path, $document->fresh()->file_path);
    }

    public function test_fichiers_refuses_avec_un_message_qui_dit_quoi_faire(): void
    {
        $this->enGestion($this->admin());

        $this->post('/gestion/documents', ['title' => 'Statuts', 'visibility' => 'public', 'fichier' => UploadedFile::fake()->create('statuts.docx', 30, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')])
            ->assertSessionHasErrors(['fichier' => 'Le document doit être un PDF ou une image (JPG, PNG). Depuis Word : Fichier → Enregistrer sous → PDF.']);
        $this->post('/gestion/documents', ['title' => 'Statuts', 'visibility' => 'public', 'fichier' => UploadedFile::fake()->create('statuts.pdf', 16 * 1024 + 1, 'application/pdf')])
            ->assertSessionHasErrors(['fichier' => 'Le document ne doit pas dépasser 16 Mo : enregistrez-le en PDF compressé, ou scannez-le en noir et blanc.']);
        // Fichier refusé par PHP lui-même (limite du serveur) : le message dit pourquoi, au lieu de « Réessayez ».
        $refuseParPhp = new UploadedFile(UploadedFile::fake()->create('scan.pdf', 10)->getPathname(), 'scan.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);
        $this->post('/gestion/documents', ['title' => 'Statuts', 'visibility' => 'public', 'fichier' => $refuseParPhp])
            ->assertSessionHasErrors(['fichier' => "Le document n'a pas pu être envoyé : il dépasse sans doute 16 Mo. Enregistrez-le en PDF compressé, puis réessayez."]);
        $this->post('/gestion/documents', ['title' => 'Statuts', 'visibility' => 'public'])
            ->assertSessionHasErrors(['fichier' => 'Choisissez le fichier à mettre en ligne.']);
        $this->post('/gestion/documents', ['title' => '', 'visibility' => 'tous', 'fichier' => UploadedFile::fake()->create('statuts.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors(['title', 'visibility']);

        $this->assertSame(0, Document::count());
        $this->assertSame([], Storage::disk('local')->allFiles('documents'));

        // Au-delà de la limite d'envoi du serveur (post_max_size), une page qui dit quoi faire.
        $this->get('/gestion/documents');
        $this->withServerVariables(['CONTENT_LENGTH' => (string) (1024 ** 3)])->post('/gestion/documents')
            ->assertStatus(413)->assertSee('Fichier trop lourd')->assertSee('la taille maximale est indiquée sous le champ');
    }

    public function test_un_scan_de_15_mo_est_accepte_limite_16_mo(): void
    {
        $this->enGestion($this->admin());
        $this->get('/gestion/documents')->assertSee('16 Mo au plus');

        $document = $this->deposer('Statuts scannés', VisibiliteDocument::Public, UploadedFile::fake()->create('statuts-scan.pdf', 15 * 1024, 'application/pdf'));

        $this->assertSame(15 * 1024 * 1024, $document->file_size);
        $this->assertSame("15,0\u{00A0}Mo", $document->taille());
    }

    public function test_seul_l_administrateur_gere_les_documents(): void
    {
        $this->enGestion($this->admin());
        $menu = $this->get('/gestion/adherents')->getContent();
        $this->assertStringContainsString('Documents</a>', $menu);
        $document = $this->deposer('Statuts', VisibiliteDocument::Adherents);
        $this->post('/deconnexion');

        foreach ([Role::Gestionnaire, Role::Consultation] as $role) {
            $this->enGestion($this->compteGestion($role));
            $this->assertStringNotContainsString('Documents</a>', $this->get('/gestion/adherents')->getContent());
            $this->get('/gestion/documents')->assertForbidden();
            $this->get(route('gestion.documents.edit', $document))->assertForbidden();
            $this->get(route('gestion.documents.fichier', $document))->assertForbidden();
            $this->post('/gestion/documents', ['title' => 'Faux', 'visibility' => 'public', 'fichier' => UploadedFile::fake()->create('faux.pdf', 10, 'application/pdf')])->assertForbidden();
            $this->put(route('gestion.documents.update', $document), ['title' => 'Faux', 'visibility' => 'public'])->assertForbidden();
            $this->post('/deconnexion');
        }

        $this->assertSame(1, Document::count());
        $this->assertSame('Statuts', $document->fresh()->title);
        $this->get('/gestion/documents')->assertRedirect(route('connexion'));
    }
}
