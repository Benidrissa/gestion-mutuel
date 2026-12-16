<?php

/*
 * Réglages techniques du site. Les valeurs métier (montants, délais, durées de sécurité)
 * ne sont PAS ici : ce sont des paramètres datés, en base (table settings, voir
 * App\Domain\Parametres\Parametre).
 */
return [
    'nom' => 'Mutuelle Chrétienne et Solidarité et de Développement',
    'sigle' => 'MCSD',
    'slogan' => 'Ensemble, allons plus loin.',

    // Indicatif ajouté aux numéros saisis sans indicatif international.
    'indicatif' => env('MCSD_INDICATIF', '+225'),

    // Adhérent qui coche « Rester connecté sur cet appareil » : 7 jours.
    'duree_rester_connecte_minutes' => 7 * 24 * 60,

    // Sauvegardes : dossier non public, conservation en jours.
    'sauvegardes' => [
        'dossier' => 'sauvegardes',
        'conservation_jours' => 30,
    ],
];
