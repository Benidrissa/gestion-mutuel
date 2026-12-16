<?php

namespace App\Http\Controllers\Public;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\VisibiliteDocument;
use App\Http\Controllers\Controller;
use App\Models\BoardMember;
use App\Models\Document;
use App\Services\ChiffresCles;
use App\Support\ContenuSite;
use Illuminate\View\View;

class AccueilController extends Controller
{
    public function index(Parametres $p, ChiffresCles $chiffres): View
    {
        $bureau = $p->oui(Parametre::AfficherBureau)
            ? BoardMember::where('is_visible', true)->orderBy('position')->get()
            : collect();

        return view('public.accueil', [
            'frais' => $p->entier(Parametre::FraisParPersonne),
            'forfait' => $p->entier(Parametre::ForfaitFamille),
            'carence' => $p->entier(Parametre::DureeCarenceMois),
            'appui' => $p->entier(Parametre::MontantAppui),
            'chiffres' => $chiffres->afficher(),
            'accroche' => ContenuSite::texte('accroche'),
            'histoire' => ContenuSite::lignes('histoire'),
            'objectifs' => ContenuSite::lignes('objectifs'),
            'contact' => [
                'Adresse' => ContenuSite::texte('contact_adresse'),
                'Téléphone' => ContenuSite::texte('contact_telephone'),
                'E-mail' => ContenuSite::texte('contact_email'),
                'Permanence' => ContenuSite::texte('contact_permanence'),
            ],
            'bureau' => $bureau,
            'documents' => Document::visiblesPour([VisibiliteDocument::Public->value])->get(),
        ]);
    }

    public function donnees(): View
    {
        return view('public.donnees', ['texte' => ContenuSite::texte('donnees_personnelles')]);
    }
}
