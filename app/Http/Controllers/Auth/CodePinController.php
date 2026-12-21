<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivationToken;
use App\Models\PinResetToken;
use App\Services\AccesService;
use App\Services\AppareilService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Code PIN oublié (lien par e-mail), activation du compte, changement d'un code provisoire. */
class CodePinController extends Controller
{
    public function oublie(): View
    {
        return view('auth.code-pin-oublie');
    }

    /** Réponse identique que le compte existe ou non. */
    public function envoyerLien(Request $request, AccesService $acces): RedirectResponse
    {
        $request->validate(['login' => ['required', 'string', 'max:150']]);
        $acces->demanderReinitialisation($request->input('login'), $request->ip());

        return back()->with('ok', 'Si une adresse e-mail est enregistrée pour ce compte, un lien vient d\'y être envoyé. Il est valable '
            .app(\App\Domain\Parametres\Parametres::class)->entier(\App\Domain\Parametres\Parametre::DureeLienMinutes).' minutes.');
    }

    public function formulaireJeton(string $jeton, AccesService $acces, string $type = 'reinitialisation'): View
    {
        $classe = $type === 'activation' ? ActivationToken::class : PinResetToken::class;
        $ligne = $acces->jetonValable($classe, $jeton);

        return view('auth.code-pin-nouveau', [
            'jeton' => $jeton, 'valable' => $ligne !== null, 'type' => $type,
            'longueur' => $ligne ? $acces->longueurMin($ligne->user) : 4,
            'action' => $type === 'activation' ? route('activation.post', $jeton) : route('pin.reinitialiser.post', $jeton),
        ]);
    }

    public function enregistrerJeton(Request $request, string $jeton, AccesService $acces, string $type = 'reinitialisation'): RedirectResponse
    {
        $classe = $type === 'activation' ? ActivationToken::class : PinResetToken::class;
        $ligne = $acces->jetonValable($classe, $jeton);
        if (! $ligne) {
            return back()->with('erreur', 'Ce lien n\'est plus valable. Demandez-en un nouveau.');
        }
        $request->validate(['pin' => ['required', 'string', 'confirmed']]);

        $user = $acces->utiliserJeton($ligne, $request->input('pin'));
        Auth::login($user);
        $request->session()->regenerate();
        // Le nouveau code a fait oublier tous les appareils du compte : la session ne dépend plus d'aucun.
        $request->session()->forget([AppareilService::CLE_SESSION, AppareilService::CLE_DEMANDE]);

        return ConnexionController::destination($user)->with('ok', 'Votre code PIN est enregistré.');
    }

    public function activation(string $jeton, AccesService $acces): View
    {
        return $this->formulaireJeton($jeton, $acces, 'activation');
    }

    public function activer(Request $request, string $jeton, AccesService $acces): RedirectResponse
    {
        return $this->enregistrerJeton($request, $jeton, $acces, 'activation');
    }

    /** Code provisoire : à changer à la première connexion. */
    public function changer(Request $request, AccesService $acces): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user->pin_temporary) {
            return ConnexionController::destination($user);
        }

        return view('auth.code-pin-changer', ['longueur' => $acces->longueurMin($user)]);
    }

    public function enregistrerChangement(Request $request, AccesService $acces): RedirectResponse
    {
        $request->validate(['pin' => ['required', 'string', 'confirmed']]);
        $user = $request->user();
        $acces->definirPin($user, $request->input('pin'), 'code_provisoire_remplace');

        return ConnexionController::destination($user->fresh())->with('ok', 'Votre nouveau code PIN est enregistré.');
    }
}
