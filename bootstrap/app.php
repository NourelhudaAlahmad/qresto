<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureDeploymentIsSafe;
use App\Http\Middleware\EnsureStaffAccountCanAuthenticate;
use App\Http\Middleware\EnsureTableSession;
use App\Http\Middleware\ExtendRememberedSession;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetCurrentRestaurant;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetSecurityHeaders;
use App\Services\Auth\StaffLoginDestination;
use App\Support\ErrorPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: [
            'appearance',
            'sidebar_state',
            // Read on unknown URLs too, where no middleware decrypts (ErrorPage).
            'locale',
        ]);

        // Every request, the /up health check and webhooks included: a
        // production deploy with development defaults is refused (#59).
        $middleware->prepend(EnsureDeploymentIsSafe::class);

        // Clickjacking, sniffing, referrer and camera policy (and HSTS in
        // production) on every response, error pages included.
        $middleware->append(SetSecurityHeaders::class);

        $middleware->alias([
            'table.session' => EnsureTableSession::class,
            'staff.auth.check' => EnsureStaffAccountCanAuthenticate::class,
        ]);

        // A signed-in person who opens /login (or any guest page) goes to
        // their own working screen, not the old starter-kit dashboard (#70).
        $middleware->redirectUsersTo(
            fn (Request $request): string => app(StaffLoginDestination::class)->for($request->user()),
        );

        // Before the session starts, so a remembered login gets its longer
        // lifetime (#51).
        $middleware->web(prepend: [
            ExtendRememberedSession::class,
        ]);

        $middleware->web(append: [
            SetCurrentRestaurant::class,
            EnsureAccountIsActive::class,
            HandleAppearance::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureStaffAccountCanAuthenticate::class,
        ]);

        // Scope route model binding to the signed-in person's restaurant.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetCurrentRestaurant::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Card data must never reach the session store (sessions live in the
        // database). Laravel flashes every input on a validation error
        // except these; the card form keeps its own values client-side.
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'card_number',
            'card_expiry',
            'card_cvc',
        ]);

        // Designed 403/404/429/500/503 pages (App\Support\ErrorPage).
        $exceptions->respond(
            fn (Response $response, Throwable $exception, Request $request) => ErrorPage::render($response, $exception, $request),
        );

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || $request->expectsJson(),
        );
    })->create();
