<?php

namespace App\Http\Controllers\Gestion;

use App\Enums\MotifRefus;
use App\Enums\StatutDemande;
use App\Http\Controllers\Controller;
use App\Models\MembershipRequest;
use App\Services\AdhesionService;
use App\Services\DemandeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Demandes d'adhésion en ligne : examen, doublons, vérifications, complément, refus. */
class DemandeController extends Controller
{
    private const FILTRES = [
        'a_traiter' => 'À traiter', 'nouvelle' => 'Nouvelles', 'a_completer' => 'À compléter',
        'validee' => 'Validées', 'refusee' => 'Refusées', 'archivee' => 'Archivées',
    ];

    public function index(Request $request, DemandeService $service, AdhesionService $adhesions, ?MembershipRequest $demande = null): View
    {
        $filtre = array_key_exists($request->query('filtre'), self::FILTRES) ? $request->query('filtre') : 'a_traiter';
        $requete = fn () => MembershipRequest::query();
        $appliquer = fn ($q, $f) => $f === 'a_traiter'
            ? $q->whereIn('status', [StatutDemande::Nouvelle->value, StatutDemande::ACompleter->value])
            : $q->where('status', $f);

        $comptes = [];
        foreach (array_keys(self::FILTRES) as $f) {
            $comptes[$f] = $appliquer($requete(), $f)->count();
        }

        $detail = null;
        if ($demande?->exists) {
            $d = $demande->data;
            $nbFamille = count(array_filter($d['persons'] ?? [], fn ($p) => in_array($p['relation'] ?? '', ['conjoint', 'enfant'], true)));
            $autres = array_values(array_filter($d['persons'] ?? [], fn ($p) => ($p['relation'] ?? '') === 'autre'));
            $lignes = $adhesions->lignesFrais($nbFamille, array_map(fn ($p) => $p['name'], $autres), CarbonImmutable::today());
            $detail = [
                'doublons' => $service->doublons($demande),
                'frais' => \App\Domain\Adhesion\FraisInitial::total($lignes),
            ];
        }

        return view('gestion.demandes', [
            'filtres' => self::FILTRES, 'filtre' => $filtre, 'comptes' => $comptes,
            'demandes' => $appliquer($requete(), $filtre)->orderByDesc('created_at')->paginate(25)->withQueryString(),
            'demande' => $demande?->exists ? $demande : null,
            'detail' => $detail,
            'motifs' => collect(MotifRefus::cases())->mapWithKeys(fn ($m) => [$m->value => $m->libelle()])->all(),
        ]);
    }

    public function show(Request $request, MembershipRequest $demande, DemandeService $service, AdhesionService $adhesions): View
    {
        return $this->index($request, $service, $adhesions, $demande);
    }

    public function verifications(Request $request, MembershipRequest $demande, DemandeService $service): RedirectResponse
    {
        $cases = [];
        foreach (['numero_confirme', 'identite_verifiee', 'contact_demande', 'frais_recu'] as $cle) {
            $cases[$cle] = $request->boolean($cle);
        }
        $service->enregistrerVerifications($demande, $cases, $request->user());

        return back()->with('ok', 'Vérifications enregistrées.');
    }

    public function completer(Request $request, MembershipRequest $demande, DemandeService $service): RedirectResponse
    {
        $v = $request->validate([
            'missing_note' => ['required', 'string', 'max:500'],
            'prevenu' => ['required', Rule::in(['telephone', 'email'])],
        ]);
        $service->demanderComplement($demande, $v['missing_note'], $v['prevenu'], $request->user());

        return back()->with('ok', 'Demande passée en « À compléter ».');
    }

    public function refuser(Request $request, MembershipRequest $demande, DemandeService $service): RedirectResponse
    {
        $v = $request->validate([
            'refusal_reason' => ['required', Rule::enum(MotifRefus::class)],
            'internal_comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $service->refuser($demande, MotifRefus::from($v['refusal_reason']), $v['internal_comment'] ?? null, $request->user());

        return redirect()->route('gestion.demandes.index')->with('ok', "Demande {$demande->reference} refusée.");
    }
}
