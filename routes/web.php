<?php

use App\Http\Controllers\Public\AccueilController;
use App\Http\Controllers\Public\DemandeController;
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
