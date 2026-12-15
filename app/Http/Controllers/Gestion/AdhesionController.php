<?php

namespace App\Http\Controllers\Gestion;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Http\Controllers\Controller;
use App\Http\Requests\NouvelleAdhesionRequest;
use App\Models\Adherent;
use App\Models\MembershipRequest;
use App\Services\AdhesionService;
use App\Services\DemandeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Nouvelle adhésion : fiche en 6 sections, remplie avec l'adhérent ou reprise d'une demande validée. */
class AdhesionController extends Controller
{
    public function create(Request $request, Parametres $p, DemandeService $demandes): View
    {
        $this->authorize('create', Adherent::class);
        $demande = $request->query('demande') ? MembershipRequest::find($request->query('demande')) : null;
        if ($demande && ! $demande->status->estATraiter()) {
            $demande = null;
        }
        $aujourdhui = CarbonImmutable::today();

        return view('gestion.adhesion', [
            'demande' => $demande,
            'prerempli' => $demande ? $demandes->versFormulaire($demande) : null,
            'frais' => $p->entier(Parametre::FraisParPersonne, $aujourdhui),
            'forfait' => $p->entier(Parametre::ForfaitFamille, $aujourdhui),
            'inclus' => $p->oui(Parametre::AdherentInclusForfaitFamille, $aujourdhui),
            'carence' => $p->entier(Parametre::DureeCarenceMois, $aujourdhui),
            'finCarence' => \App\Domain\Adhesion\Carence::fin($aujourdhui, $p->entier(Parametre::DureeCarenceMois, $aujourdhui)),
        ]);
    }

    public function store(NouvelleAdhesionRequest $request, AdhesionService $adhesions): RedirectResponse
    {
        $demande = $request->integer('demande_id') ? MembershipRequest::find($request->integer('demande_id')) : null;
        if ($demande && ! $demande->status->estATraiter()) {
            throw ValidationException::withMessages(['demande_id' => 'Cette demande est déjà traitée.']);
        }
        $adherent = $adhesions->creer($request->donnees(), $request->user(), $demande);

        return redirect()->route('gestion.adherents.show', $adherent)
            ->with('ok', "Adhésion enregistrée : matricule {$adherent->matricule}.".($adherent->email ? '' : " Sans e-mail : générez un code PIN provisoire depuis la fiche (Accès en ligne)."));
    }
}
