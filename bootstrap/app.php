<?php

use App\Admin\Console\GrantPlatformAdminCommand;
use App\Admin\Console\RevokePlatformAdminCommand;
use App\Admin\Middleware\EnsureNotPlatformAdmin;
use App\Admin\Middleware\EnsurePendingPlatformAdmin;
use App\Admin\Middleware\EnsurePlatformAdmin;
use App\Edition\Console\InstallCommand;
use App\Edition\Middleware\EnsureSignupOpen;
use App\Edition\Middleware\RequireInstallMode;
use App\Http\Middleware\EnsureOnboardingFinished;
use App\Http\Middleware\HandleInertiaRequests;
use App\Logging\RedactingLogManager;
use App\Operations\Console\ProductionCheckCommand;
use App\PublicPages\Middleware\ResolvePublicOrganization;
use App\Security\Console\RecoverAccountCommand;
use App\Security\InertiaErrorResponse;
use App\Security\Middleware\AssignRequestId;
use App\Security\Middleware\NoReferrer;
use App\Security\Middleware\SecurityHeaders;
use App\Security\SensitiveInput;
use App\Security\ThrottledResponse;
use App\Tenancy\Middleware\EnsureCurrentOrganization;
use App\Tenancy\Middleware\ResolveCurrentOrganization;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\MalformedUrlException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\Middleware\AuthenticateSession;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withCommands([
        // F-010: platform-admin grant/revoke (constructor-injected services).
        GrantPlatformAdminCommand::class,
        RevokePlatformAdminCommand::class,
        // F-018: first run of a self-hosted install.
        InstallCommand::class,
        // F-009 B11c: staff-assisted account recovery.
        RecoverAccountCommand::class,
        // F-009 C2: production configuration check.
        ProductionCheckCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            // A password change or reset signs out other sessions (F-001 A9, A12).
            AuthenticateSession::class,
            ResolveCurrentOrganization::class,
            HandleInertiaRequests::class,
        ]);

        // Route model binding must see the current organization (F-009 A2);
        // public pages then replace it with the slug's organization (F-002 AC-7).
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveCurrentOrganization::class,
        );
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolvePublicOrganization::class,
        );
        // A user without an organization, or still onboarding, is redirected before a
        // seller-owned binding can 404 (F-001 E1/E2, F-007 AC-35).
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureCurrentOrganization::class,
        );
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureOnboardingFinished::class,
        );
        // The platform admin is turned away from seller routes right after `auth`:
        // before a limiter counts the request, onboarding redirects or a
        // seller-owned binding can answer (F-010).
        $middleware->prependToPriorityList(
            before: ThrottleRequests::class,
            prepend: EnsureNotPlatformAdmin::class,
        );

        // A route a single install does not offer answers 404 before `auth`
        // can redirect a guest to sign-in (F-018 A4).
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: RequireInstallMode::class,
        );

        $middleware->alias([
            'no-referrer' => NoReferrer::class,
            'organization' => EnsureCurrentOrganization::class,
            'onboarded' => EnsureOnboardingFinished::class,
            'public-organization' => ResolvePublicOrganization::class,
            // F-010, ADR-0011: the platform-admin gate and its TOTP challenge guard.
            'platform-admin' => EnsurePlatformAdmin::class,
            'platform-admin.pending' => EnsurePendingPlatformAdmin::class,
            'not-platform-admin' => EnsureNotPlatformAdmin::class,
            // F-018, ADR-0043: install mode (single seller vs platform).
            'install-mode' => RequireInstallMode::class,
            'signup-open' => EnsureSignupOpen::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // F-009 B1: unhandled exceptions go to Sentry when SENTRY_LARAVEL_DSN is set (scrubbed, ADR-0044).
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A path that is not valid UTF-8 names no page: the same Bahasa 404 as an unknown slug (F-002 AC-3).
        $exceptions->map(MalformedUrlException::class, fn (MalformedUrlException $e) => new NotFoundHttpException($e->getMessage(), $e));

        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => ThrottledResponse::render($e, $request));

        // F-009 R7: Inertia visits get an Inertia page, not the HTML error page in a modal.
        $exceptions->respond(fn (Response $response, Throwable $e, Request $request) => InertiaErrorResponse::render($response, $request));

        // Never send passwords or tokens back into the session as old input.
        $exceptions->dontFlash(SensitiveInput::FIELDS);
    })->create();

// F-009 R9: Laravel's emergency logger takes no taps; ours redacts like every
// channel. Bound here, before any provider can resolve and cache the logger.
$app->singleton('log', fn ($app) => new RedactingLogManager($app));

return $app;
