<?php

use App\Http\Middleware\EntetesSecurite;
use App\Http\Middleware\ExigerCodePinDefinitif;
use App\Http\Middleware\ExigerDoubleVerification;
use App\Http\Middleware\ExigerRole;
use App\Http\Middleware\ForcerHttps;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [ForcerHttps::class], append: [EntetesSecurite::class]);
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
