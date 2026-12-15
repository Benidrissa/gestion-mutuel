<?php

namespace App\Http\Controllers\Gestion;

use App\Http\Controllers\Controller;
use App\Services\SauvegardeService;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sauvegardes : administrateur seulement ; chaque téléchargement est journalisé. */
class SauvegardeController extends Controller
{
    public function store(Request $request, SauvegardeService $sauvegardes): RedirectResponse
    {
        $nom = $sauvegardes->sauvegarder();
        Journal::enregistrer('sauvegarde.creee', null, null, ['fichier' => $nom], null, $request->user());

        return back()->with('ok', "Sauvegarde créée : {$nom}.");
    }

    public function telecharger(Request $request, string $nom, SauvegardeService $sauvegardes): StreamedResponse
    {
        $chemin = $sauvegardes->chemin($nom);
        abort_unless($chemin, 404);
        Journal::enregistrer('sauvegarde.telechargee', null, null, ['fichier' => $nom], null, $request->user());

        return Storage::disk('local')->download($chemin, $nom);
    }
}
