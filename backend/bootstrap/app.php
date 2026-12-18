<?php

use App\Http\Middleware\EnsureBoundPeriode;
use App\Http\Middleware\EnsureNotRegionalLeader;
use App\Http\Middleware\EnsureNotTwoFactorPending;
use App\Http\Middleware\EnsurePeriodeNotExpired;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeadersMiddleware::class);

        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            EnsurePeriodeNotExpired::class
        );

        // Lock the active year before binding, then check the resolved records inside that lock.
        $middleware->group('periode.not_expired', [
            EnsurePeriodeNotExpired::class,
            EnsureBoundPeriode::class,
        ]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'forbid.regional_leader' => EnsureNotRegionalLeader::class,
            'two_factor.fully_authenticated' => EnsureNotTwoFactorPending::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
