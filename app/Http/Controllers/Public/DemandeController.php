<?php

namespace App\Http\Controllers\Public;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Http\Controllers\Controller;
use App\Http\Requests\DemandeAdhesionRequest;
use App\Services\DemandeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Demande d'adhésion en ligne, sans compte (R11). */
class DemandeController extends Controller
{
    public function create(Request $request, Parametres $p): View
    {
        // Question anti-robot simple, sans service extérieur : un petit calcul.
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        $request->session()->put('robot_reponse', $a + $b);

        return view('public.demande', [
            'question' => "combien font {$a} + {$b} ?",
            'frais' => $p->entier(Parametre::FraisParPersonne),
            'forfait' => $p->entier(Parametre::ForfaitFamille),
            'inclus' => $p->oui(Parametre::AdherentInclusForfaitFamille),
        ]);
    }

    public function store(DemandeAdhesionRequest $request, DemandeService $demandes): RedirectResponse
    {
        $donnees = $request->donneesDemande();
        $demande = $demandes->creer($donnees, $request->ip());
        $request->session()->forget('robot_reponse');

        return redirect()->route('adhesion.envoyee')->with([
            'reference' => $demande->reference,
            'telephone' => tel_masque($demande->phone),
            'avec_email' => filled($donnees['adherent']['email']),
        ]);
    }

    public function envoyee(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('reference')) {
            return redirect()->route('adhesion.create');
        }

        return view('public.demande-envoyee');
    }
}
