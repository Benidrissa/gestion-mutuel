<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Menus des espaces adhérent et gestion (menu latéral sur ordinateur, barre d'onglets en bas
 * sur téléphone). Une entrée n'apparaît que si sa route existe et que le compte peut l'ouvrir.
 */
class Navigation
{
    /** @return list<array{route: string, libelle: string, court: string, icone: string, actif: string, compteur?: int, onglet: bool}> */
    public static function adherent(int $nonLus = 0): array
    {
        return array_values(array_filter([
            ['route' => 'espace.accueil', 'libelle' => 'Tableau de bord', 'court' => 'Accueil', 'icone' => 'maison', 'actif' => 'espace.accueil', 'onglet' => true],
            ['route' => 'espace.personnes', 'libelle' => 'Mes personnes déclarées', 'court' => 'Personnes', 'icone' => 'personnes', 'actif' => 'espace.personnes', 'onglet' => true],
            ['route' => 'espace.cotisations', 'libelle' => 'Mes cotisations', 'court' => 'Cotisations', 'icone' => 'carte', 'actif' => 'espace.cotisations', 'onglet' => true],
            ['route' => 'espace.notifications', 'libelle' => 'Notifications', 'court' => 'Messages', 'icone' => 'cloche', 'actif' => 'espace.notifications*', 'compteur' => $nonLus, 'onglet' => true],
            ['route' => 'espace.compte', 'libelle' => 'Mon compte', 'court' => 'Compte', 'icone' => 'compte', 'actif' => 'espace.compte*', 'onglet' => true],
        ], fn (array $e) => Route::has($e['route'])));
    }

    /**
     * Gestionnaire : les opérations ; consultation : les opérations en lecture ; administrateur :
     * adhérents, paramètres, documents, journal. Reprise des données : gestionnaire et administrateur,
     * en dernier (pour l'administrateur, dans « Plus »). Les quatre premières entrées deviennent les onglets du téléphone.
     */
    public static function gestion(User $user, int $demandes = 0): array
    {
        $entrees = array_values(array_filter([
            ['route' => 'gestion.accueil', 'libelle' => 'Tableau de bord', 'court' => 'Accueil', 'icone' => 'maison', 'actif' => 'gestion.accueil', 'droit' => 'operations.lire'],
            ['route' => 'gestion.adherents.index', 'libelle' => 'Adhérents', 'court' => 'Adhérents', 'icone' => 'personnes', 'actif' => 'gestion.adherents.*', 'droit' => 'gestion.lire'],
            ['route' => 'gestion.demandes.index', 'libelle' => 'Demandes en ligne', 'court' => 'Demandes', 'icone' => 'boite', 'actif' => 'gestion.demandes.*', 'compteur' => $demandes, 'droit' => 'operations.lire'],
            ['route' => 'gestion.paiements.index', 'libelle' => 'Paiements', 'court' => 'Paiements', 'icone' => 'carte', 'actif' => 'gestion.paiements.*', 'droit' => 'operations.lire'],
            ['route' => 'gestion.adhesions.create', 'libelle' => 'Nouvelle adhésion', 'court' => 'Adhésion', 'icone' => 'ajout', 'actif' => 'gestion.adhesions.*', 'droit' => 'operations.saisir'],
            ['route' => 'gestion.deces.index', 'libelle' => 'Décès et appels', 'court' => 'Décès', 'icone' => 'liste', 'actif' => 'gestion.deces.*', 'droit' => 'operations.lire'],
            ['route' => 'gestion.communications.index', 'libelle' => 'Communications', 'court' => 'Messages', 'icone' => 'message', 'actif' => 'gestion.communications.*', 'droit' => 'operations.lire'],
            ['route' => 'gestion.parametres.index', 'libelle' => 'Paramètres', 'court' => 'Paramètres', 'icone' => 'reglages', 'actif' => 'gestion.parametres.*', 'droit' => 'admin'],
            ['route' => 'gestion.documents.index', 'libelle' => 'Documents', 'court' => 'Documents', 'icone' => 'document', 'actif' => 'gestion.documents.*', 'droit' => 'admin'],
            ['route' => 'gestion.journal', 'libelle' => 'Journal des saisies', 'court' => 'Journal', 'icone' => 'liste', 'actif' => 'gestion.journal', 'droit' => 'admin'],
            ['route' => 'gestion.reprise.index', 'libelle' => 'Reprise des données', 'court' => 'Reprise', 'icone' => 'import', 'actif' => 'gestion.reprise.*', 'droit' => 'donnees.importer'],
        ], fn (array $e) => Route::has($e['route']) && $user->can($e['droit'])));

        foreach ($entrees as $i => $e) {
            $entrees[$i]['onglet'] = $i < 4;
        }

        return $entrees;
    }
}
