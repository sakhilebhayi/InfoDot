<?php

namespace App\Http;

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\CanonicalRedirects;
use App\Http\Middleware\CaptureAcquisition;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EndSuspendedSession;
use App\Http\Middleware\EnsureModerator;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnterSignInFlow;
use App\Http\Middleware\Oidc\AnswerLinkPreview;
use App\Http\Middleware\Oidc\EnforceOidcRules;
use App\Http\Middleware\Oidc\EnforcePlatformEntitlement;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RecordUxSignals;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RefuseDemonstrationAccount;
use App\Http\Middleware\RememberPendingAuthorize;
use App\Http\Middleware\RequestTiming;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleAccountForms;
use App\Http\Middleware\TouchLastActive;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use App\Http\Middleware\VerifyKnowledgeSignature;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Jetstream\Http\Middleware\AuthenticateSession;

/**
 * The HTTP middleware: what runs on every request, the order some of them must run in, the web and API groups, and the named middleware routes can ask for.
 */
class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        TrustProxies::class,
        AssignRequestId::class,
        RequestTiming::class,
        HandleCors::class,
        PreventRequestsDuringMaintenance::class,
        ValidatePostSize::class,
        TrimStrings::class,
        ConvertEmptyStringsToNull::class,
        CanonicalRedirects::class,
        SecurityHeaders::class,
        ThrottleAccountForms::class,
        RecordUxSignals::class, // R-12: counts only (also sees addresses no route answers); off unless UX_SIGNALS=true
    ];

    /**
     * Laravel's own priority list with three additions (R-54, and the link preview a chat asks for). `Authenticate` is on that list, so it always runs ahead of
     * middleware that is not, whatever order a route names them in. The authorize endpoint's house rules and the step that
     * remembers a valid pending request must see a signed-out visitor BEFORE the redirect to sign-in, or a bad request would
     * be parked as "where to go after sign-in" and a good one would never be remembered.
     *
     * @var string[]
     */
    protected $middlewarePriority = [
        HandlePrecognitiveRequests::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        EnforceOidcRules::class,
        AnswerLinkPreview::class,
        RememberPendingAuthorize::class,
        AuthenticatesRequests::class,
        ThrottleRequests::class,
        ThrottleRequestsWithRedis::class,
        AuthenticatesSessions::class,
        SubstituteBindings::class,
        Authorize::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            AuthenticateSession::class,
            TouchLastActive::class,
            EndSuspendedSession::class, // a suspended account's open session ends on its next request
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            EnterSignInFlow::class, // R-54: sign-in, registration and password pages take their platform from the flow id in their address
            CaptureAcquisition::class, // R-59 1A: where a sign-up came from (one first-party cookie, only on a tagged arrival)
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            SubstituteBindings::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array<string, class-string|string>
     */
    protected $routeMiddleware = [
        'auth' => Authenticate::class,
        'auth.basic' => AuthenticateWithBasicAuth::class,
        'cache.headers' => SetCacheHeaders::class,
        'can' => Authorize::class,
        'guest' => RedirectIfAuthenticated::class,
        'knowledge.signed' => VerifyKnowledgeSignature::class,
        'moderator' => EnsureModerator::class,
        'platform.admin' => EnsurePlatformAdmin::class,
        'sso.preview' => AnswerLinkPreview::class,
        'sso.pending' => RememberPendingAuthorize::class,
        'platform.entitled' => EnforcePlatformEntitlement::class,
        'not-demo' => RefuseDemonstrationAccount::class,
        'oidc.enforce' => EnforceOidcRules::class,
        'password.confirm' => RequirePassword::class,
        'signed' => ValidateSignature::class,
        'throttle' => ThrottleRequests::class,
        'verified' => EnsureEmailIsVerified::class,
    ];
}
