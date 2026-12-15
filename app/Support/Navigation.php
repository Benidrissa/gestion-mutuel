<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Menus des espaces adhérent et gestion (menu latéral sur ordinateur, barre d'onglets en bas
 * sur téléphone). Une entrée n'apparaît que si sa route existe.
 */
class Navigation
{
    /** @return list<array{route: string, libelle: string, court: string, icone: string, actif: string, compteur?: int, onglet: bool}> */
    public static function adherent(int $nonLus = 0): array
    {
        return self::filtrer([
            ['route' => 'espace.accueil', 'libelle' => 'Tableau de bord', 'court' => 'Accueil', 'icone' => 'maison', 'actif' => 'espace.accueil', 'onglet' => true],
            ['route' => 'espace.personnes', 'libelle' => 'Mes personnes déclarées', 'court' => 'Personnes', 'icone' => 'personnes', 'actif' => 'espace.personnes', 'onglet' => true],
            ['route' => 'espace.cotisations', 'libelle' => 'Mes cotisations', 'court' => 'Cotisations', 'icone' => 'carte', 'actif' => 'espace.cotisations', 'onglet' => true],
            ['route' => 'espace.notifications', 'libelle' => 'Notifications', 'court' => 'Messages', 'icone' => 'cloche', 'actif' => 'espace.notifications*', 'compteur' => $nonLus, 'onglet' => true],
            ['route' => 'espace.compte', 'libelle' => 'Mon compte', 'court' => 'Compte', 'icone' => 'compte', 'actif' => 'espace.compte*', 'onglet' => true],
        ]);
    }

    public static function gestion(int $demandes = 0, bool $admin = false, bool $saisie = true): array
    {
        return self::filtrer([
            ['route' => 'gestion.accueil', 'libelle' => 'Tableau de bord', 'court' => 'Accueil', 'icone' => 'maison', 'actif' => 'gestion.accueil', 'onglet' => true],
            ['route' => 'gestion.adherents.index', 'libelle' => 'Adhérents', 'court' => 'Adhérents', 'icone' => 'personnes', 'actif' => 'gestion.adherents.*', 'onglet' => true],
            ['route' => 'gestion.demandes.index', 'libelle' => 'Demandes en ligne', 'court' => 'Demandes', 'icone' => 'boite', 'actif' => 'gestion.demandes.*', 'compteur' => $demandes, 'onglet' => true],
            ['route' => 'gestion.paiements.index', 'libelle' => 'Paiements', 'court' => 'Paiements', 'icone' => 'carte', 'actif' => 'gestion.paiements.*', 'onglet' => true],
            ['route' => 'gestion.adhesions.create', 'libelle' => 'Nouvelle adhésion', 'court' => 'Nouvelle adhésion', 'icone' => '', 'actif' => 'gestion.adhesions.*', 'onglet' => false, 'saisie' => true],
            ['route' => 'gestion.deces.index', 'libelle' => 'Décès et appels', 'court' => 'Décès et appels', 'icone' => '', 'actif' => 'gestion.deces.*', 'onglet' => false],
            ['route' => 'gestion.communications.index', 'libelle' => 'Communications', 'court' => 'Communications', 'icone' => '', 'actif' => 'gestion.communications.*', 'onglet' => false],
            ['route' => 'gestion.parametres.index', 'libelle' => 'Paramètres', 'court' => 'Paramètres', 'icone' => '', 'actif' => 'gestion.parametres.*', 'onglet' => false, 'admin' => true],
            ['route' => 'gestion.journal', 'libelle' => 'Journal des saisies', 'court' => 'Journal', 'icone' => '', 'actif' => 'gestion.journal', 'onglet' => false, 'admin' => true],
        ], $admin, $saisie);
    }

    /** Garde les entrées dont la route existe et que le compte peut ouvrir. */
    private static function filtrer(array $entrees, bool $admin = true, bool $saisie = true): array
    {
        return array_values(array_filter($entrees, fn (array $e) => Route::has($e['route'])
            && ($admin || ! ($e['admin'] ?? false)) && ($saisie || ! ($e['saisie'] ?? false))));
    }
}
