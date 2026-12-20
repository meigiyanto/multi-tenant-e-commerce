<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveStoreFromDomain;
use App\Http\Middleware\SetTeamUrlDefaults;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withCommands([__DIR__.'/../app/Console/Commands'])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->validateCsrfTokens(except: [
            'payments/midtrans/notification',
            'webhooks/notification-deliveries/*',
            'webhooks/fonnte/*',
            'webhooks/komerce/*',
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->routeIs('storefront.*')) {
                return route('storefront.account.login', ['storeSubdomain' => $request->route('storeSubdomain')]);
            }

            return route('login');
        });

        $middleware->redirectUsersTo(function (Request $request): string {
            $customer = $request->user('customer');
            if ($customer !== null && $request->routeIs('storefront.*')) {
                return route('storefront.account.index', ['storeSubdomain' => $request->route('storeSubdomain')]);
            }

            $user = $request->user('web');

            if ($user?->isPlatformAdmin()) {
                return route('platform.admin.teams.index');
            }

            $team = $user?->current_team_id ? $user->currentTeam : null;

            return $team
                ? route('dashboard', ['current_team' => $team->slug])
                : route('home');
        });

        $middleware->alias([
            'store.domain' => ResolveStoreFromDomain::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SetTeamUrlDefaults::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
