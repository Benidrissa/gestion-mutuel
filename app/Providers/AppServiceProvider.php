<?php

namespace App\Providers;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\StatutDemande;
use App\Enums\VisibiliteDocument;
use App\Models\Document;
use App\Models\MembershipRequest;
use App\Models\MessageRecipient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Parametres::class);
    }

    public function boot(): void
    {
        // Dates immuables partout : un calcul de date ne modifie jamais la date d'origine.
        Date::use(CarbonImmutable::class);

        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        // Droits par rôle, vérifiés côté serveur (voir aussi app/Policies et docs/01, 1.3) :
        // - opérations (tableau de bord, demandes, adhésions, paiements, décès et appels, messages) :
        //   le gestionnaire seul saisit, la consultation lit, l'administrateur n'y a pas accès ;
        // - fiche adhérent (téléphones, personnes, statut, ayant droit, code provisoire, déblocage) :
        //   gestionnaire et administrateur ;
        // - reprise des données (import du classeur Excel) : gestionnaire et administrateur
        //   (décision du porteur du projet, 16/12/2026) ;
        // - paramètres, comptes de gestion, journal, export, sauvegardes, documents : administrateur seul.
        Gate::define('gestion.lire', fn (User $user) => $user->estGestion());
        Gate::define('operations.lire', fn (User $user) => $user->estGestion() && ! $user->estAdmin());
        Gate::define('operations.saisir', fn (User $user) => $user->estGestionnaire());
        Gate::define('fiche.saisir', fn (User $user) => $user->peutSaisir());
        Gate::define('donnees.importer', fn (User $user) => $user->peutSaisir());
        Gate::define('admin', fn (User $user) => $user->estAdmin());

        // Limites de débit, en plus des règles métier (06-securite.md, 6.1 et 6.5). Les opérateurs
        // mobiles partagent souvent une adresse IP entre beaucoup d'abonnés : limites larges.
        RateLimiter::for('demandes', fn (Request $r) => Limit::perHour(20)->by($r->ip())->response(
            fn () => back()->withInput()->withErrors(['adherent.phone' => 'Trop de demandes envoyées depuis cette connexion. Réessayez dans une heure.'])));
        RateLimiter::for('connexion', fn (Request $r) => Limit::perMinute(30)->by($r->ip())->response(
            fn () => back()->withInput($r->only('login'))->withErrors(['login' => 'Trop de tentatives depuis cette connexion. Réessayez dans une minute.'])));
        RateLimiter::for('lien-pin', fn (Request $r) => Limit::perHour(10)->by($r->ip())->response(
            fn () => back()->withErrors(['login' => 'Trop de demandes depuis cette connexion. Réessayez plus tard.'])));

        // Dates dans les messages d'erreur : « aujourd'hui », « le 10/01/2025 ».
        foreach (['before', 'before_or_equal', 'after', 'after_or_equal'] as $regle) {
            Validator::replacer($regle, function ($message, $attribut, $r, $parametres, $validateur) {
                $p = $parametres[0] ?? '';
                $texte = match (true) {
                    $p === 'today' => "aujourd'hui",
                    $p === 'tomorrow' => 'demain',
                    $p === 'yesterday' => 'hier',
                    (bool) preg_match('/^\d{4}-\d{2}-\d{2}/', $p) => 'le '.date_fr($p),
                    default => $validateur->getDisplayableAttribute($p),
                };

                return str_replace(':date', $texte, $message);
            });
        }

        // Données communes aux gabarits.
        View::composer('components.layouts.public', function ($view) {
            $view->with('afficherBureau', (bool) app(Parametres::class)->oui(Parametre::AfficherBureau));
            $view->with('afficherDocuments', Document::where('visibility', VisibiliteDocument::Public->value)->exists());
        });
        View::composer('components.layouts.adherent', function ($view) {
            $user = auth()->user();
            $view->with('nonLus', $user?->adherent_id
                ? MessageRecipient::where('adherent_id', $user->adherent_id)->whereNull('read_at')->count() : 0);
        });
        View::composer('components.layouts.gestion', function ($view) {
            $view->with('demandesATraiter', MembershipRequest::whereIn('status', [StatutDemande::Nouvelle->value, StatutDemande::ACompleter->value])->count());
        });
    }
}
