<?php

namespace App\Http\Controllers\Adherent;

use App\Http\Controllers\Controller;
use App\Services\AccesService;
use App\Services\AppareilService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Mon compte : informations en lecture seule ; l'adhérent peut seulement changer son code PIN. */
class CompteController extends Controller
{
    public function index(Request $request, AccesService $acces): View
    {
        $user = $request->user();

        return view('adherent.compte', [
            'user' => $user,
            'adherent' => $user->adherent->load('currentPhones'),
            'longueur' => $acces->longueurMin($user),
        ]);
    }

    public function changerPin(Request $request, AccesService $acces): RedirectResponse
    {
        $request->validate([
            'pin_actuel' => ['required', 'string'],
            'pin' => ['required', 'string', 'confirmed'],
        ]);
        $user = $request->user();
        if (! Hash::check($request->input('pin_actuel'), $user->pin_hash)) {
            throw ValidationException::withMessages(['pin_actuel' => 'Le code PIN actuel est incorrect.']);
        }
        $acces->definirPin($user, $request->input('pin'), 'espace_adherent');
        // Le changement de code fait oublier tous les appareils ; celui-ci, où le code actuel vient
        // d'être saisi, est mémorisé de nouveau (nouveau jeton) s'il l'était.
        if ($request->session()->pull(AppareilService::CLE_SESSION) !== null) {
            $request->session()->put(AppareilService::CLE_DEMANDE, true);
        }

        return back()->with('ok', 'Votre code PIN est modifié. Un message de confirmation vous a été envoyé.');
    }
}
