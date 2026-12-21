<?php

namespace App\Http\Controllers\Gestion;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\BoardMember;
use App\Models\SiteContent;
use App\Models\User;
use App\Services\AccesService;
use App\Services\ChiffresCles;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Paramètres (administrateur principal) : règles datées avec historique, comptes de gestion et
 * rôles, sécurité des accès, contenu du site public.
 */
class ParametreController extends Controller
{
    public const GROUPES = ['regles' => 'Règles de la mutuelle', 'securite' => 'Sécurité des accès', 'communications' => 'Envoi des e-mails', 'site' => 'Site public'];

    public function index(Parametres $p, ChiffresCles $chiffres): View
    {
        $groupes = [];
        foreach (self::GROUPES as $cle => $titre) {
            $groupes[$cle] = ['titre' => $titre, 'parametres' => array_map(fn (Parametre $x) => [
                'parametre' => $x,
                'valeur' => $p->valeur($x),
                'ligne' => $p->ligneEnVigueur($x),
                'prochaine' => $p->prochaineValeur($x),
                'historique' => $p->historique($x),
            ], Parametre::duGroupe($cle))];
        }

        return view('gestion.parametres', [
            'groupes' => $groupes,
            'comptes' => User::where('role', '!=', Role::Adherent->value)->orderByRaw("CASE role WHEN 'admin' THEN 0 WHEN 'gestionnaire' THEN 1 ELSE 2 END")->orderBy('name')->get(),
            'textes' => SiteContent::orderBy('id')->get(),
            'chiffres' => $this->chiffresCles($chiffres),
            'bureau' => BoardMember::orderBy('position')->get(),
            'roles' => collect(Role::gestion())->mapWithKeys(fn ($r) => [$r->value => $r->libelle()])->all(),
            'sauvegardes' => \Illuminate\Support\Facades\Route::has('gestion.sauvegardes.telecharger') ? app(\App\Services\SauvegardeService::class)->liste() : collect(),
        ]);
    }

    /** Nouvelle valeur à partir d'une date d'effet (aujourd'hui ou plus tard) : l'historique est conservé. */
    public function modifier(Request $request, Parametres $p): RedirectResponse
    {
        $request->merge(['value' => is_string($request->input('value')) ? preg_replace('/[\s\x{00A0}]/u', '', $request->input('value')) : $request->input('value')]);
        $v = $request->validate([
            'key' => ['required', Rule::enum(Parametre::class)],
            'value' => ['required', 'integer', 'min:0', 'max:100000000'],
            'effective_from' => ['required', 'date', 'after_or_equal:today'],
        ], [
            'effective_from.after_or_equal' => "La date d'effet ne peut pas être dans le passé : un changement ne s'applique qu'à partir de sa date d'effet.",
            'value.integer' => 'Saisissez un nombre entier, sans virgule.',
        ], ['value' => 'valeur', 'effective_from' => "date d'effet"]);

        $parametre = Parametre::from($v['key']);
        if ($parametre->type() === 'booleen' && ! in_array((int) $v['value'], [0, 1], true)) {
            throw ValidationException::withMessages(['value' => 'Choisissez oui ou non.']);
        }
        $minimum = match ($parametre) {
            Parametre::PinLongueurMin, Parametre::PinLongueurMinGestion => 4,
            Parametre::EssaisAvantBlocage, Parametre::BlocagesAvantAdmin, Parametre::DureeBlocageMinutes, Parametre::DureeLienMinutes,
            Parametre::DureeCodeProvisoireHeures, Parametre::DureeAppareilMemoriseJours, Parametre::DemandesMaxParJour, Parametre::EmailsParLot, Parametre::LotsParHeure,
            Parametre::DureeCarenceMois, Parametre::DelaiPaiementJours, Parametre::MontantParPosition, Parametre::DelaiArchivageDemandesJours,
            Parametre::ConfirmationNumerosMois => 1,
            default => 0,
        };
        if ((int) $v['value'] < $minimum) {
            throw ValidationException::withMessages(['value' => "La valeur doit être au moins {$minimum}."]);
        }

        $ancienne = $p->valeur($parametre);
        $valeur = $parametre->type() === 'booleen' ? (bool) (int) $v['value'] : (int) $v['value'];
        $effet = CarbonImmutable::parse($v['effective_from']);
        $setting = $p->definir($parametre, $valeur, $effet, $request->user());
        Journal::enregistrer('parametre.modifie', $setting, ['valeur' => $parametre->formater($ancienne)], [
            'libelle' => $parametre->libelle(), 'valeur' => $parametre->formater($valeur), 'effet' => $effet->toDateString(),
        ], null, $request->user());

        return back()->with('ok', $parametre->libelle().' : '.$parametre->formater($valeur).' à partir du '.date_fr($effet).'. Les sommes déjà dues ne changent pas.');
    }

    // ---------- Comptes de gestion ----------

    public function creerCompte(Request $request, AccesService $acces): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'login' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,login'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'role' => ['required', Rule::in(array_map(fn ($r) => $r->value, Role::gestion()))],
        ], [], ['login' => 'identifiant', 'role' => 'rôle']);

        $user = Journal::avec('compte.cree', null, fn () => User::create([
            'role' => $v['role'], 'name' => $v['name'], 'login' => $v['login'], 'email' => $v['email'] ? mb_strtolower($v['email']) : null,
            'pin_hash' => Hash::make(\Illuminate\Support\Str::random(32)), 'is_active' => true, 'created_by' => $request->user()->id,
        ]));
        Journal::enregistrer('compte.cree', $user, null, ['identifiant' => $user->login, 'role' => $user->role->value], null, $request->user());
        $code = $acces->genererCodeProvisoire($user, $request->user());

        return back()->with('code_compte', ['nom' => $user->name, 'login' => $user->login, 'code' => $code]);
    }

    public function reinitialiserPin(Request $request, User $compte, AccesService $acces): RedirectResponse
    {
        abort_if($compte->estAdherent(), 404);
        $code = $acces->genererCodeProvisoire($compte, $request->user());

        return back()->with('code_compte', ['nom' => $compte->name, 'login' => $compte->login, 'code' => $code]);
    }

    public function reinitialiserTotp(Request $request, User $compte, AccesService $acces): RedirectResponse
    {
        abort_if($compte->estAdherent(), 404);
        $acces->reinitialiserTotp($compte, $request->user());

        return back()->with('ok', "Double vérification de {$compte->name} réinitialisée : il la réactivera à sa prochaine connexion.");
    }

    public function debloquer(Request $request, User $compte, AccesService $acces): RedirectResponse
    {
        $acces->debloquer($compte, $request->user());

        return back()->with('ok', "Accès de {$compte->name} débloqué.");
    }

    public function basculerActif(Request $request, User $compte): RedirectResponse
    {
        abort_if($compte->estAdherent(), 404);
        if ($compte->id === $request->user()->id) {
            throw ValidationException::withMessages(['compte' => 'Vous ne pouvez pas désactiver votre propre compte.']);
        }
        Journal::avec($compte->is_active ? 'compte.desactive' : 'compte.reactive', null, fn () => $compte->update(['is_active' => ! $compte->is_active]));

        return back()->with('ok', $compte->is_active ? "Compte de {$compte->name} réactivé." : "Compte de {$compte->name} désactivé.");
    }

    // ---------- Contenu du site public ----------

    public function contenu(Request $request, SiteContent $texte): RedirectResponse
    {
        $v = $request->validate(['body' => ['required', 'string', 'max:10000']], [], ['body' => 'texte']);
        Journal::avec('contenu.modifie', null, fn () => $texte->update(['body' => $v['body'], 'updated_by' => $request->user()->id]));
        Journal::enregistrer('contenu.modifie', $texte, null, ['texte' => $texte->title], null, $request->user());

        return back()->with('ok', "« {$texte->title} » mis à jour.");
    }

    /**
     * Chiffres clés du site public : pour chacun, calcul automatique ou valeur saisie. Le champ
     * « valeur » n'est lu que si « Valeur saisie » est choisi.
     */
    public function chiffres(Request $request, ChiffresCles $chiffres): RedirectResponse
    {
        $regles = [];
        $messages = [];
        $noms = [];
        foreach (ChiffresCles::LIBELLES as $cle => $libelle) {
            $brut = $request->input("valeur_{$cle}");
            $request->merge(["valeur_{$cle}" => is_string($brut) ? preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $brut) : $brut]);
            $regles["mode_{$cle}"] = ['required', Rule::in(['auto', 'saisie'])];
            // Calcul automatique : le champ est ignoré, même mal rempli.
            $regles["valeur_{$cle}"] = ["exclude_unless:mode_{$cle},saisie", 'required', 'integer', 'min:0', 'max:1000000000000'];
            $messages["valeur_{$cle}.required"] = 'Saisissez la valeur à afficher, ou choisissez le calcul automatique.';
            $messages["valeur_{$cle}.integer"] = 'Saisissez un nombre entier, sans virgule.';
            $noms["valeur_{$cle}"] = $libelle;
        }
        $v = $request->validate($regles, $messages, $noms);

        $choix = [];
        foreach (array_keys(ChiffresCles::LIBELLES) as $cle) {
            $choix[$cle] = $v["mode_{$cle}"] === 'saisie' ? (int) $v["valeur_{$cle}"] : null;
        }
        $changes = $chiffres->enregistrer($choix, $request->user());

        return back()->with('ok', $changes === 0 ? 'Chiffres clés : aucun changement.' : 'Chiffres clés du site public mis à jour.');
    }

    /** @return array<string, array{libelle: string, calcule: int, saisie: ?int}> */
    private function chiffresCles(ChiffresCles $chiffres): array
    {
        $calcul = $chiffres->calculer();
        $saisies = $chiffres->saisies();

        $lignes = [];
        foreach (ChiffresCles::LIBELLES as $cle => $libelle) {
            $lignes[$cle] = ['libelle' => $libelle, 'calcule' => $calcul[$cle], 'saisie' => $saisies[$cle] ?? null];
        }

        return $lignes;
    }

    public function ajouterMembreBureau(Request $request): RedirectResponse
    {
        $v = $request->validate(['name' => ['required', 'string', 'max:100'], 'role_title' => ['required', 'string', 'max:100']], [], ['role_title' => 'fonction']);
        Journal::avec('bureau.modifie', null, fn () => BoardMember::create($v + ['position' => (int) BoardMember::max('position') + 1, 'is_visible' => true, 'created_by' => $request->user()->id]));

        return back()->with('ok', 'Membre du bureau ajouté.');
    }

    public function basculerMembreBureau(Request $request, BoardMember $membre): RedirectResponse
    {
        Journal::avec('bureau.modifie', null, fn () => $membre->update(['is_visible' => ! $membre->is_visible, 'updated_by' => $request->user()->id]));

        return back()->with('ok', $membre->is_visible ? "{$membre->name} est affiché." : "{$membre->name} est masqué.");
    }
}
