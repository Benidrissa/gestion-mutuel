<?php

namespace Tests\Feature;

use App\Enums\ObjetPaiement;
use App\Models\Payment;
use App\Services\DemandeService;
use DOMDocument;
use DOMXPath;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Fil d'Ariane de l'espace de gestion : « Accueil › rubrique › page », pour revenir à l'accueil. */
class FilArianeTest extends TestCase
{
    /** Étapes du fil : [libellé, lien] (lien null pour la page en cours) ; [] s'il n'y a pas de fil. */
    private function fil(TestResponse $reponse): array
    {
        $reponse->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8">'.$reponse->getContent());
        $etapes = [];
        foreach ((new DOMXPath($dom))->query('//nav[contains(@class, "fil")]//li') as $li) {
            $lien = $li->getElementsByTagName('a')->item(0);
            $etapes[] = [trim($li->textContent), $lien?->getAttribute('href')];
        }

        return $etapes;
    }

    public function test_pas_de_fil_sur_le_tableau_de_bord(): void
    {
        $this->enGestion();
        $this->assertSame([], $this->fil($this->get(route('gestion.accueil'))));
    }

    public function test_rubrique_du_menu(): void
    {
        $this->enGestion();
        $this->assertSame([
            ['Accueil', route('gestion.accueil')],
            ['Paiements', null],
        ], $this->fil($this->get(route('gestion.paiements.index'))));
    }

    public function test_fiche_puis_modification_de_la_fiche(): void
    {
        $a = $this->adherentActif();
        $this->enGestion();

        $this->assertSame([
            ['Accueil', route('gestion.accueil')],
            ['Adhérents', route('gestion.adherents.index')],
            [$a->nom_complet, null],
        ], $this->fil($this->get(route('gestion.adherents.show', $a))));

        $this->assertSame([
            ['Accueil', route('gestion.accueil')],
            ['Adhérents', route('gestion.adherents.index')],
            [$a->nom_complet, route('gestion.adherents.show', $a)],
            ['Modifier la fiche', null],
        ], $this->fil($this->get(route('gestion.adherents.edit', $a))));
    }

    public function test_demande_et_recu(): void
    {
        $a = $this->adhesion();
        $this->payer($a, 5000, '2025-01-10', ObjetPaiement::FraisInitial);
        $demande = app(DemandeService::class)->creer(['adherent' => ['last_name' => 'Demandeur', 'first_names' => 'fictif', 'phone' => '+2250700000099'], 'persons' => [], 'beneficiary' => ['name' => 'x', 'relation' => 'y']], null);
        $this->enGestion();

        $this->assertSame([
            ['Accueil', route('gestion.accueil')],
            ['Demandes en ligne', route('gestion.demandes.index')],
            [$demande->nom_complet.' · '.$demande->reference, null],
        ], $this->fil($this->get(route('gestion.demandes.show', $demande))));

        $paiement = Payment::firstOrFail();
        $this->assertSame([
            ['Accueil', route('gestion.accueil')],
            ['Paiements', route('gestion.paiements.index', ['adherent' => $a->id])],
            ['Reçu '.$paiement->receipt_number, null],
        ], $this->fil($this->get(route('gestion.paiements.recu', $paiement))));
    }

    public function test_administrateur_accueil_sur_la_liste_des_adherents(): void
    {
        $a = $this->adherentActif();
        $this->enGestion($this->admin());

        $this->assertSame([], $this->fil($this->get(route('gestion.adherents.index'))));
        $this->assertSame([
            ['Accueil', route('gestion.adherents.index')],
            ['Paramètres', null],
        ], $this->fil($this->get(route('gestion.parametres.index'))));
        // « Adhérents » serait un second lien vers l'accueil : il n'apparaît pas.
        $this->assertSame([
            ['Accueil', route('gestion.adherents.index')],
            [$a->nom_complet, route('gestion.adherents.show', $a)],
            ['Modifier la fiche', null],
        ], $this->fil($this->get(route('gestion.adherents.edit', $a))));
    }
}
