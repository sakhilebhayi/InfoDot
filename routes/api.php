<?php

use App\Http\Controllers\Api\CommercialModeController;
use App\Http\Controllers\Api\CompanyPlatformsController;
use App\Http\Controllers\Api\Connect\ActiveCompanyController;
use App\Http\Controllers\Api\Connect\ActivityController;
use App\Http\Controllers\Api\Connect\BrainContextController;
use App\Http\Controllers\Api\Connect\CompanyLogoController;
use App\Http\Controllers\Api\Connect\PersonContextController;
use App\Http\Controllers\Api\Connect\ProcessStartController;
use App\Http\Controllers\Api\Connect\RegistryController;
use App\Http\Controllers\Api\Connect\TokenController;
use App\Http\Controllers\Api\Connect\WorkUpdateController;
use App\Http\Controllers\Api\EcosystemRedeemController;
use App\Http\Controllers\Api\FinancePlatformPlansController;
use App\Http\Controllers\Api\GigEscrowEventsController;
use App\Http\Controllers\Api\KnowledgeCandidatesController;
use App\Http\Controllers\Api\LicenceReconcileController;
use App\Http\Controllers\Api\PlatformSubscriptionEventsController;
use App\Http\Controllers\Api\ResourceRegistryController;
use App\Http\Controllers\Api\SeminarRoomWebhookController;
use App\Http\Controllers\Api\SeminarTicketEventsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn (Request $request) => $request->user());
});

// Called server to server by a Dot platform with its own database; authenticated by
// that platform's secret, not by a user session. See EcosystemRedeemController.
Route::post('/ecosystem/redeem', EcosystemRedeemController::class)
    ->middleware('throttle:ecosystem-redeem')
    ->name('api.ecosystem.redeem');

// R-50: what a company holds, for the platform that asks (its own secret, like the redeem call), under its own rate limit per calling
// platform so it never shares a bucket with sign-in redemption. See CompanyPlatformsController and the `platform-companies` limiter.
Route::get('/ecosystem/companies/{uuid}/platforms', CompanyPlatformsController::class)
    // The `api` group also applies a 60 a minute limit per address to every route here, which the redeem call shares: left on, it
    // would be a second, shared bucket in front of this one. This route answers to its own limiter only.
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:platform-companies')
    ->name('api.ecosystem.companies.platforms');

// R-81 Dot Connect: the one list of Dot platforms, read by the platforms themselves (their own secret, named in X-Dot-Platform). Answers
// 404 until CONNECT_ENABLED=true. Its own limiter per calling platform, for the same reason as the platforms read above.
Route::get('/connect/v1/registry', RegistryController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-registry')
    ->name('api.connect.registry');

// R-81 Dot Connect: one person's business context (companies, roles, active business, business profile) for the platform that asks.
Route::get('/connect/v1/people/{uuid}/context', PersonContextController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-context')
    ->name('api.connect.people.context');

// Actionable workflows W3: the company's logo, for a platform that offers it to the company's brand kit there. Same proof
// and least-privilege rule as the context read. See CompanyLogoController.
Route::get('/connect/v1/people/{uuid}/companies/{company}/logo', CompanyLogoController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-context')
    ->name('api.connect.people.company-logo');

// R-81 Dot Connect: a platform records that a person chose a business in its own switcher, so the choice follows them everywhere.
Route::put('/connect/v1/people/{uuid}/active-company', ActiveCompanyController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-context')
    ->name('api.connect.people.active-company');

// R-81 Dot Connect: a short-lived signed token one platform shows another, as itself or for a person. See TokenController.
Route::post('/connect/v1/token', TokenController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-token')
    ->name('api.connect.token');

// Work contract 0.4 (knowledge to execution Phase 3): a platform says where the record it made for a process step stands.
// Dot.Brains reads the business context it answers from (only for its pilot companies; see BrainContextController).
Route::get('/connect/v1/companies/{uuid}/brain-context', BrainContextController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:brain-context')
    ->name('api.connect.brain-context');

Route::post('/connect/v1/work-updates', WorkUpdateController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-token')
    ->name('api.connect.work-updates');

// Business workspace, W4: a platform reports the current state of a company's work there, for the company's workspace.
Route::post('/connect/v1/activity', ActivityController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-token')
    ->name('api.connect.activity');

// Knowledge to execution Phase 3: Dot.Forms says a copy came in, and the processes linked to that form start a run.
Route::post('/connect/v1/process-starts', ProcessStartController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:connect-token')
    ->name('api.connect.process-starts');

// A platform registers (and removes) pointers to the objects it owns. Authenticated by that
// platform's secret. See ResourceRegistryController.
Route::post('/ecosystem/resources', [ResourceRegistryController::class, 'store'])
    ->middleware('throttle:ecosystem-redeem')
    ->name('api.ecosystem.resources.store');
Route::delete('/ecosystem/resources/{objectUuid}', [ResourceRegistryController::class, 'destroy'])
    ->middleware('throttle:ecosystem-redeem')
    ->name('api.ecosystem.resources.destroy');

// Dot.Brain pulls the candidates for the Verified library. Authenticated by an HMAC signature made with the Brain secret
// (fails closed while the secret is unset); the rate limit runs first so guessing is throttled too. See KnowledgeCandidatesController.
Route::get('/knowledge/candidates', KnowledgeCandidatesController::class)
    ->middleware(['throttle:knowledge-candidates', 'knowledge.signed'])
    ->name('api.knowledge.candidates');

// Dot.Finance reports a paid or refunded seminar ticket. Signed with the callback secret; see SeminarTicketEventsController.
// R-76: Dot.Finance's signed events about held gig payments.
Route::post('/finance/gig-escrow-events', GigEscrowEventsController::class)
    ->middleware('throttle:finance-callbacks')
    ->name('api.finance.gig-escrow-events');

Route::post('/finance/ticket-events', SeminarTicketEventsController::class)
    ->middleware('throttle:finance-callbacks')
    ->name('api.finance.ticket-events');

// R-50: Dot.Finance reports that a company's platform subscription was paid, renewed, failed, refunded or cancelled. Signed with
// its own secret and refused entirely while that secret is unset; see PlatformSubscriptionEventsController.
Route::post('/finance/platform-subscription-events', PlatformSubscriptionEventsController::class)
    ->middleware('throttle:finance-callbacks')
    ->name('api.finance.platform-subscription-events');

// R-50: Dot.Finance reads the approved plans and bundles it may sell. Same signature and secret as the confirmations above (a GET signs the
// empty body); refused entirely while the secret is unset. See FinancePlatformPlansController.
Route::get('/finance/platform-plans', FinancePlatformPlansController::class)
    ->middleware('throttle:finance-callbacks')
    ->name('api.finance.platform-plans');

// R-53: Dot.Finance's read-only licence reconcile reads what InfoDot holds for one company's batches. Same secret and signature as the confirmations
// above; refused entirely while that secret is unset. See LicenceReconcileController.
Route::get('/licences/reconcile/{teamUuid}', LicenceReconcileController::class)
    ->middleware('throttle:finance-callbacks')
    ->name('api.licences.reconcile');

// Commercial readiness C2: Dot.Finance reads the commercial mode before it starts a payment with a live key. Signed over the method and
// path with the licence secret; refused entirely while that secret is unset. See CommercialModeController.
Route::get('/commercial/mode', CommercialModeController::class)
    ->middleware('throttle:finance-callbacks')
    ->name('api.commercial.mode');

// LiveKit tells InfoDot who connected to a seminar room. Signed with the LiveKit API secret; see SeminarRoomWebhookController.
Route::post('/seminars/livekit-webhook', SeminarRoomWebhookController::class)
    ->middleware('throttle:livekit-webhook')
    ->name('api.seminars.livekit-webhook');
