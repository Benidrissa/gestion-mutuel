<?php

use App\Http\Middleware\EntetesSecurite;
use App\Http\Middleware\ExigerCodePinDefinitif;
use App\Http\Middleware\ExigerDoubleVerification;
use App\Http\Middleware\ExigerRole;
use App\Http\Middleware\ForcerHttps;
use App\Http\Middleware\ReconnaitreAppareil;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Derrière un proxy qui termine HTTPS (Traefik, Cloudflare…), le site doit croire ses en-têtes
        // X-Forwarded-* pour savoir que la requête est en HTTPS (sinon ForcerHttps redirige en boucle).
        // TRUSTED_PROXIES : adresses ou sous-réseaux séparés par des virgules ; vide = aucun proxy.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        $middleware->web(prepend: [ForcerHttps::class], append: [ReconnaitreAppareil::class, EntetesSecurite::class]);
        // Un appareil mémorisé rouvre la session : ReconnaitreAppareil doit passer après la session et
        // avant « auth », que Laravel remonte sinon devant les middlewares ajoutés au groupe web.
        $middleware->appendToPriorityList(ShareErrorsFromSession::class, ReconnaitreAppareil::class);
        $middleware->alias([
            'role' => ExigerRole::class,
            'totp' => ExigerDoubleVerification::class,
            'pin.definitif' => ExigerCodePinDefinitif::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('connexion'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->estGestion() ? route('gestion.accueil') : route('espace.accueil'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
