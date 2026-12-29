<?php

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
        // Resolve the interface language on every web request (after the session is
        // available, so a user's saved preference and a guest's session choice apply).
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\AddSecurityHeaders::class,
            // A staff member inside a student's panel: view only, or as the student (StudentActing).
            \App\Http\Middleware\ActingAsStudent::class,
            // A Link header for the page's CSS and JS (from @vite), so the browser — and Cloudflare's Early Hints,
            // which sends it before the page is ready — starts fetching them while the server is still working.
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        // The app runs behind the hosting platform's HTTPS reverse proxy: trust its forwarded
        // scheme/host headers so generated URLs, redirects and secure cookies use https.
        $middleware->trustProxies(at: '*');

        // One address per page: /index.php/... is sent to the same page without it.
        $middleware->append(\App\Http\Middleware\RedirectIndexPhp::class);

        // The super admin's chosen design (view overrides) for every request, error pages included.
        $middleware->append(\App\Http\Middleware\ApplyAppearance::class);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'perm' => \App\Http\Middleware\EnsurePermission::class,
            'password.changed' => \App\Http\Middleware\EnsurePasswordChanged::class,
            'account.active' => \App\Http\Middleware\EnsureAccountActive::class,
            'feature' => \App\Http\Middleware\EnsureFeature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Email + bell the staff about errors in production (throttled per error; see ErrorAlertService).
        // Runs only for exceptions Laravel reports — never 404s, validation or auth failures.
        $exceptions->report(function (\Throwable $e): void {
            app(\App\Services\Monitoring\ErrorAlertService::class)->report($e);
        });

        // The fallback route (end of routes/web.php) answers GET only. A form or file sent to an address that matches
        // nothing else would then read "405"; it is simply not found.
        $exceptions->map(function (\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e) {
            $routes = collect(app('router')->getRoutes()->getRoutes())->reject(fn ($route) => $route->isFallback);

            return $routes->contains(fn ($route) => $route->matches(request(), false))
                ? $e
                : new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('', $e);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
