<?php

use App\Http\Controllers\Adherent;
use App\Http\Controllers\Auth\CodePinController;
use App\Http\Controllers\Auth\ConnexionController;
use App\Http\Controllers\Auth\DoubleVerificationController;
use App\Http\Controllers\Gestion;
use App\Http\Controllers\Public\AccueilController;
use App\Http\Controllers\Public\DemandeController;
use App\Http\Controllers\Public\DocumentController;
use Illuminate\Support\Facades\Route;

/*
 * Routes du site : public, espace adhérent (/espace), espace de gestion (/gestion).
 * Les droits sont vérifiés côté serveur (middlewares et politiques), jamais seulement à l'affichage.
 */

// ---------- Site public ----------
Route::get('/', [AccueilController::class, 'index'])->name('accueil');
Route::get('/donnees-personnelles', [AccueilController::class, 'donnees'])->name('donnees');
Route::get('/adhesion', [DemandeController::class, 'create'])->name('adhesion.create');
Route::post('/adhesion', [DemandeController::class, 'store'])->middleware('throttle:demandes')->name('adhesion.store');
Route::get('/adhesion/envoyee', [DemandeController::class, 'envoyee'])->name('adhesion.envoyee');
Route::get('/documents/{document}', [DocumentController::class, 'telecharger'])->name('documents.telecharger');

// ---------- Connexion ----------
Route::middleware('guest')->group(function () {
    Route::get('/connexion', [ConnexionController::class, 'create'])->name('connexion');
    Route::post('/connexion', [ConnexionController::class, 'store'])->middleware('throttle:connexion')->name('connexion.post');
    Route::get('/code-pin-oublie', [CodePinController::class, 'oublie'])->name('pin.oublie');
    Route::post('/code-pin-oublie', [CodePinController::class, 'envoyerLien'])->middleware('throttle:lien-pin')->name('pin.oublie.post');
});
Route::get('/code-pin/nouveau/{jeton}', [CodePinController::class, 'formulaireJeton'])->name('pin.reinitialiser');
Route::post('/code-pin/nouveau/{jeton}', [CodePinController::class, 'enregistrerJeton'])->middleware('throttle:lien-pin')->name('pin.reinitialiser.post');
Route::get('/activation/{jeton}', [CodePinController::class, 'activation'])->name('activation');
Route::post('/activation/{jeton}', [CodePinController::class, 'activer'])->middleware('throttle:lien-pin')->name('activation.post');

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', [ConnexionController::class, 'destroy'])->name('deconnexion');
    Route::get('/code-pin/changer', [CodePinController::class, 'changer'])->name('pin.changer');
    Route::post('/code-pin/changer', [CodePinController::class, 'enregistrerChangement'])->name('pin.changer.post');

    Route::middleware(['role:gestion', 'pin.definitif'])->group(function () {
        Route::get('/double-verification', [DoubleVerificationController::class, 'create'])->name('totp');
        Route::post('/double-verification', [DoubleVerificationController::class, 'store'])->middleware('throttle:connexion')->name('totp.post');
        Route::post('/double-verification/activation', [DoubleVerificationController::class, 'activer'])->middleware('throttle:connexion')->name('totp.activer');
        Route::get('/double-verification/codes-de-secours', [DoubleVerificationController::class, 'codes'])->name('totp.codes');
    });
});

// ---------- Espace adhérent (consultation seule) ----------
Route::middleware(['auth', 'role:adherent', 'pin.definitif'])->prefix('espace')->name('espace.')->group(function () {
    Route::get('/', [Adherent\EspaceController::class, 'accueil'])->name('accueil');
    Route::get('/personnes', [Adherent\EspaceController::class, 'personnes'])->name('personnes');
    Route::get('/cotisations', [Adherent\EspaceController::class, 'cotisations'])->name('cotisations');
    Route::get('/notifications', [Adherent\EspaceController::class, 'notifications'])->name('notifications');
    Route::post('/notifications/tout-lu', [Adherent\EspaceController::class, 'toutLu'])->name('notifications.lues');
    Route::get('/recus/{paiement}', [Adherent\EspaceController::class, 'recu'])->name('recu');
    Route::get('/documents/{document}', [Adherent\EspaceController::class, 'document'])->name('documents.telecharger');
    Route::get('/compte', [Adherent\CompteController::class, 'index'])->name('compte');
    Route::post('/compte/code-pin', [Adherent\CompteController::class, 'changerPin'])->name('compte.pin');
});

// ---------- Espace de gestion : double vérification obligatoire ----------
// Droits (docs/01, 1.3) : opérations au gestionnaire (la consultation lit, l'administrateur n'y a
// pas accès) ; fiche adhérent au gestionnaire et à l'administrateur ; réglages à l'administrateur.
Route::middleware(['auth', 'role:gestion', 'pin.definitif', 'totp'])->prefix('gestion')->name('gestion.')->group(function () {
    // Accueil : tableau de bord ; l'administrateur arrive sur la liste des adhérents.
    Route::get('/', [Gestion\AccueilController::class, 'index'])->name('accueil');

    // Adhérents : tous les comptes de gestion lisent la liste et la fiche.
    Route::get('/adherents', [Gestion\AdherentController::class, 'index'])->name('adherents.index');
    Route::get('/adherents/export', [Gestion\AdherentController::class, 'export'])->middleware('can:admin')->name('adherents.export');
    Route::get('/adherents/{adherent}', [Gestion\AdherentController::class, 'show'])->name('adherents.show');

    // Opérations, en lecture : gestionnaire et consultation.
    Route::middleware('can:operations.lire')->group(function () {
        Route::get('/demandes', [Gestion\DemandeController::class, 'index'])->name('demandes.index');
        Route::get('/demandes/{demande}', [Gestion\DemandeController::class, 'show'])->name('demandes.show');
        Route::get('/paiements', [Gestion\PaiementController::class, 'index'])->name('paiements.index');
        Route::get('/paiements/{paiement}/recu', [Gestion\PaiementController::class, 'recu'])->name('paiements.recu');
        Route::get('/deces', [Gestion\DecesController::class, 'index'])->name('deces.index');
        Route::get('/deces/{deces}/justificatif', [Gestion\DecesController::class, 'justificatif'])->name('deces.justificatif');
        Route::get('/communications', [Gestion\CommunicationController::class, 'index'])->name('communications.index');
    });

    // Opérations, en saisie : gestionnaire seul.
    Route::middleware('can:operations.saisir')->group(function () {
        Route::get('/adhesions/nouvelle', [Gestion\AdhesionController::class, 'create'])->name('adhesions.create');
        Route::post('/adhesions', [Gestion\AdhesionController::class, 'store'])->name('adhesions.store');
        Route::post('/demandes/{demande}/verifications', [Gestion\DemandeController::class, 'verifications'])->name('demandes.verifications');
        Route::post('/demandes/{demande}/completer', [Gestion\DemandeController::class, 'completer'])->name('demandes.completer');
        Route::post('/demandes/{demande}/refuser', [Gestion\DemandeController::class, 'refuser'])->name('demandes.refuser');
        Route::post('/paiements', [Gestion\PaiementController::class, 'store'])->name('paiements.store');
        Route::post('/paiements/{paiement}/annuler', [Gestion\PaiementController::class, 'annuler'])->name('paiements.annuler');
        Route::post('/deces', [Gestion\DecesController::class, 'store'])->name('deces.store');
        Route::post('/deces/{deces}/decision', [Gestion\DecesController::class, 'decider'])->name('deces.decision');
        Route::post('/deces/{deces}/versement', [Gestion\DecesController::class, 'versement'])->name('deces.versement');
        Route::post('/appels', [Gestion\DecesController::class, 'lancerAppel'])->name('appels.store');
        Route::post('/appels/{appel}/cloturer', [Gestion\DecesController::class, 'cloturer'])->name('appels.cloturer');
        Route::post('/communications', [Gestion\CommunicationController::class, 'store'])->name('communications.store');
        Route::post('/communications/automatiques', [Gestion\CommunicationController::class, 'automatiques'])->name('communications.automatiques');
    });

    // Reprise des données (P22) : modèle Excel, vérification du classeur, import confirmé.
    // Gestionnaire et administrateur (décision du porteur du projet, 16/12/2026).
    Route::middleware('can:donnees.importer')->group(function () {
        Route::get('/reprise', [Gestion\RepriseController::class, 'index'])->name('reprise.index');
        Route::get('/reprise/modele', [Gestion\RepriseController::class, 'modele'])->name('reprise.modele');
        Route::post('/reprise', [Gestion\RepriseController::class, 'verifier'])->name('reprise.verifier');
        Route::post('/reprise/importer', [Gestion\RepriseController::class, 'importer'])->name('reprise.importer');
        Route::post('/reprise/annuler', [Gestion\RepriseController::class, 'annuler'])->name('reprise.annuler');
    });

    // Fiche adhérent et accès en ligne : gestionnaire et administrateur.
    Route::middleware('can:fiche.saisir')->group(function () {
        Route::get('/adherents/{adherent}/modifier', [Gestion\AdherentController::class, 'edit'])->name('adherents.edit');
        Route::put('/adherents/{adherent}', [Gestion\AdherentController::class, 'update'])->name('adherents.update');
        Route::post('/adherents/{adherent}/statut', [Gestion\AdherentController::class, 'statut'])->name('adherents.statut');
        Route::post('/adherents/{adherent}/telephone', [Gestion\AdherentController::class, 'telephone'])->name('adherents.telephone');
        Route::post('/adherents/{adherent}/telephones/{telephone}/confirmer', [Gestion\AdherentController::class, 'confirmerTelephone'])->name('adherents.telephone.confirmer');
        Route::post('/adherents/{adherent}/ayant-droit', [Gestion\AdherentController::class, 'ayantDroit'])->name('adherents.ayant-droit');
        Route::post('/adherents/{adherent}/personnes', [Gestion\AdherentController::class, 'ajouterPersonne'])->name('adherents.personnes.store');
        Route::post('/adherents/{adherent}/personnes/{personne}/retirer', [Gestion\AdherentController::class, 'retirerPersonne'])->name('adherents.personnes.retirer');
        Route::post('/adherents/{adherent}/acces/activation', [Gestion\AdherentController::class, 'renvoyerActivation'])->name('adherents.acces.activation');
        Route::post('/adherents/{adherent}/acces/debloquer', [Gestion\AdherentController::class, 'debloquer'])->name('adherents.acces.debloquer');
        Route::post('/adherents/{adherent}/acces/code-provisoire', [Gestion\AdherentController::class, 'codeProvisoire'])->name('adherents.acces.provisoire');
    });

    // Réglages : administrateur principal seul.
    Route::middleware('can:admin')->group(function () {
        Route::get('/journal', [Gestion\JournalController::class, 'index'])->name('journal');
        Route::get('/parametres', [Gestion\ParametreController::class, 'index'])->name('parametres.index');
        Route::post('/parametres', [Gestion\ParametreController::class, 'modifier'])->name('parametres.modifier');
        Route::post('/parametres/comptes', [Gestion\ParametreController::class, 'creerCompte'])->name('parametres.comptes.store');
        Route::post('/parametres/comptes/{compte}/code-pin', [Gestion\ParametreController::class, 'reinitialiserPin'])->name('parametres.comptes.pin');
        Route::post('/parametres/comptes/{compte}/double-verification', [Gestion\ParametreController::class, 'reinitialiserTotp'])->name('parametres.comptes.totp');
        Route::post('/parametres/comptes/{compte}/debloquer', [Gestion\ParametreController::class, 'debloquer'])->name('parametres.comptes.debloquer');
        Route::post('/parametres/comptes/{compte}/actif', [Gestion\ParametreController::class, 'basculerActif'])->name('parametres.comptes.actif');
        Route::post('/parametres/textes/{texte}', [Gestion\ParametreController::class, 'contenu'])->name('parametres.textes');
        Route::post('/parametres/chiffres', [Gestion\ParametreController::class, 'chiffres'])->name('parametres.chiffres');
        Route::post('/parametres/bureau', [Gestion\ParametreController::class, 'ajouterMembreBureau'])->name('parametres.bureau.store');
        Route::post('/parametres/bureau/{membre}', [Gestion\ParametreController::class, 'basculerMembreBureau'])->name('parametres.bureau.basculer');
        // Documents à télécharger (statuts, règlement intérieur…) : site public ou espace adhérent.
        Route::get('/documents', [Gestion\DocumentController::class, 'index'])->name('documents.index');
        Route::post('/documents', [Gestion\DocumentController::class, 'store'])->name('documents.store');
        Route::get('/documents/{document}/modifier', [Gestion\DocumentController::class, 'edit'])->name('documents.edit');
        Route::put('/documents/{document}', [Gestion\DocumentController::class, 'update'])->name('documents.update');
        Route::get('/documents/{document}/fichier', [Gestion\DocumentController::class, 'telecharger'])->name('documents.fichier');
        Route::post('/sauvegardes', [Gestion\SauvegardeController::class, 'store'])->name('sauvegardes.store');
        Route::get('/sauvegardes/{nom}', [Gestion\SauvegardeController::class, 'telecharger'])->name('sauvegardes.telecharger');
    });
});
