<?php

namespace App\Providers;

use App\Domain\Parametres\Parametres;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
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
    }
}
