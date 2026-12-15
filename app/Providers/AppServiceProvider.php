<?php

namespace App\Providers;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\StatutDemande;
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

        // Droits par rôle, vérifiés côté serveur (voir aussi app/Policies).
        Gate::define('gestion.lire', fn (User $user) => $user->estGestion());
        Gate::define('gestion.saisir', fn (User $user) => $user->peutSaisir());
        Gate::define('admin', fn (User $user) => $user->estAdmin());

        // Limites de débit, en plus des règles métier (06-securite.md, 6.1 et 6.5). Les opérateurs
        // mobiles partagent souvent une adresse IP entre beaucoup d'abonnés : limites larges.
        RateLimiter::for('demandes', fn (Request $r) => Limit::perHour(20)->by($r->ip())->response(
            fn () => back()->withInput()->withErrors(['adherent.phone' => 'Trop de demandes envoyées depuis cette connexion. Réessayez dans une heure.'])));
        RateLimiter::for('connexion', fn (Request $r) => Limit::perMinute(30)->by($r->ip())->response(
            fn () => back()->withInput($r->only('login'))->withErrors(['login' => 'Trop de tentatives depuis cette connexion. Réessayez dans une minute.'])));
        RateLimiter::for('lien-pin', fn (Request $r) => Limit::perHour(10)->by($r->ip())->response(
            fn () => back()->withErrors(['login' => 'Trop de demandes depuis cette connexion. Réessayez plus tard.'])));

        // Données communes aux gabarits.
        View::composer('components.layouts.public', function ($view) {
            $view->with('afficherBureau', (bool) app(Parametres::class)->oui(Parametre::AfficherBureau));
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
