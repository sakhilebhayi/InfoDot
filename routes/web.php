<?php

use App\Http\Controllers\AccountsDeskController;
use App\Http\Controllers\AchievementsController;
use App\Http\Controllers\Analytics\AnalyticsController;
use App\Http\Controllers\AppointmentRequestController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthorContentController;
use App\Http\Controllers\BookingClosuresController;
use App\Http\Controllers\BookingHoursController;
use App\Http\Controllers\BookingProvidersController;
use App\Http\Controllers\BookingPublicController;
use App\Http\Controllers\BookingReportsController;
use App\Http\Controllers\BookingSettingsController;
use App\Http\Controllers\BookingTypesController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\BrandingImageController;
use App\Http\Controllers\BusinessAppointmentsController;
use App\Http\Controllers\BusinessAskController;
use App\Http\Controllers\BusinessCollectionController;
use App\Http\Controllers\BusinessDirectoryController;
use App\Http\Controllers\BusinessFeatureController;
use App\Http\Controllers\BusinessGoalController;
use App\Http\Controllers\BusinessInboxController;
use App\Http\Controllers\BusinessInsightsController;
use App\Http\Controllers\BusinessProcessController;
use App\Http\Controllers\BusinessProfileController;
use App\Http\Controllers\BusinessRelationshipController;
use App\Http\Controllers\BusinessReportController;
use App\Http\Controllers\BusinessShowcaseController;
use App\Http\Controllers\BusinessStandingController;
use App\Http\Controllers\BusinessTrustDeskController;
use App\Http\Controllers\BusinessVerificationController;
use App\Http\Controllers\CapturePreviewController;
use App\Http\Controllers\CompanyActivityController;
use App\Http\Controllers\ConnectedPlatformsController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\Earn\CopyAndChallengeController;
use App\Http\Controllers\Earn\EarnController;
use App\Http\Controllers\Earn\PackReviewController;
use App\Http\Controllers\Earn\PartnerController;
use App\Http\Controllers\Earn\StarterKitController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\ExpertiseSharingController;
use App\Http\Controllers\Gigs\GigModerationController;
use App\Http\Controllers\Gigs\GigsController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomepageEventController;
use App\Http\Controllers\IdentityDeskController;
use App\Http\Controllers\JoinLinkController;
use App\Http\Controllers\JourneyDeskController;
use App\Http\Controllers\JourneyProgressController;
use App\Http\Controllers\JourneySetupController;
use App\Http\Controllers\Knowledge\PickerController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LibraryEntryController;
use App\Http\Controllers\MyBookingsController;
use App\Http\Controllers\NoticesController;
use App\Http\Controllers\NotificationPreferencesController;
use App\Http\Controllers\Onboarding\BusinessController;
use App\Http\Controllers\Onboarding\DiscoveryController;
use App\Http\Controllers\Onboarding\GrowthController;
use App\Http\Controllers\Onboarding\JourneyStepController;
use App\Http\Controllers\Onboarding\KnowledgeController;
use App\Http\Controllers\Onboarding\RecommendationsController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\PlatformAccessController;
use App\Http\Controllers\PlatformCatalogueController;
use App\Http\Controllers\PlatformLaunchController;
use App\Http\Controllers\PlatformPlansController;
use App\Http\Controllers\PlatformStatusController;
use App\Http\Controllers\PointsController;
use App\Http\Controllers\ProcessInsightsController;
use App\Http\Controllers\ProcessLibraryController;
use App\Http\Controllers\ProcessRunController;
use App\Http\Controllers\ProcessTemplateController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\ReferralsController;
use App\Http\Controllers\ReputationController;
use App\Http\Controllers\ReputationRingsController;
use App\Http\Controllers\ResourceOpenController;
use App\Http\Controllers\SeminarInvoicesController;
use App\Http\Controllers\SeminarModerationController;
use App\Http\Controllers\SeminarP2pController;
use App\Http\Controllers\SeminarPaymentsModerationController;
use App\Http\Controllers\SeminarPayoutsController;
use App\Http\Controllers\SeminarRoomController;
use App\Http\Controllers\SeminarsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SupportEnquiriesController;
use App\Http\Controllers\TeamBillingController;
use App\Http\Controllers\TeamLicencesController;
use App\Http\Controllers\TemplateReviewController;
use App\Http\Controllers\TopicAssignmentController;
use App\Http\Controllers\TopicsController;
use App\Http\Controllers\TopicSuggestionsController;
use App\Http\Controllers\UxFrictionController;
use App\Http\Controllers\VerificationDeskController;
use App\Http\Controllers\WebManifestController;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EndSuspendedSession;
use App\Http\Middleware\ExplainFailedUpload;
use App\Http\Middleware\VerifyCsrfToken;
use App\Livewire\EcosystemWidget;
use App\Livewire\Moderation\Library as ModerationLibrary;
use App\Livewire\Moderation\Queue as ModerationQueue;
use App\Livewire\Moderation\Topics as ModerationTopics;
use App\Services\Sso\PlatformContext;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Jetstream\Http\Middleware\AuthenticateSession;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::post('/csp-report', CspReportController::class)->middleware('throttle:60,1,csp-report')->name('csp.report');
Route::get('/ready', ReadinessController::class)->middleware('throttle:60,1,ready')->name('ready');
Route::get('/', function () {
    return view('welcome');
})->name('welcome');

// R-80: the homepage reports what it is doing as counts (button presses, how far the story is read). Nothing about the visitor is kept.
Route::post('/home/track/{event}', HomepageEventController::class)->whereIn('event', HomepageEventController::events())->middleware('throttle:60,1,home.track')->name('home.track');

// The public pages a crawler may index (R-17 §13). Everything else is behind sign-in.
// The business directory and business pages (R-33): open to visitors for businesses that chose
// "anyone"; each page decides who may see it from the business's own setting.
// The public list of process templates, titles only (owner, 2026-12-11).
Route::get('/business-processes', ProcessLibraryController::class)->middleware('throttle:120,1,process-library')->name('process-library');
Route::get('/businesses', [BusinessDirectoryController::class, 'index'])->middleware('throttle:120,1,businesses')->name('businesses.index');
Route::get('/businesses/featured', [BusinessFeatureController::class, 'rules'])->middleware('throttle:60,1,businesses.featured')->name('businesses.featured');
// Contact actions on a business page, and passing the page on, are counted for the business's insights (R-33 §9): a count, nothing about the visitor.
Route::post('/business/{team:uuid}/track/{action}', [BusinessInsightsController::class, 'track'])->whereIn('action', ['call', 'email', 'website', 'map', 'share'])->middleware('throttle:60,1,business.track')->name('business.track');
// R-64 phase 8: stopping the daily summary from the email itself. Signed, so only a message we sent can use it; no sign-in needed.
Route::get('/journey/unsubscribe/{user}', [NotificationPreferencesController::class, 'journeyUnsubscribe'])->whereNumber('user')->middleware(['signed', 'throttle:30,1,journey.unsubscribe'])->name('journey.unsubscribe');
Route::post('/journey/unsubscribe/{user}', [NotificationPreferencesController::class, 'journeyConfirm'])->whereNumber('user')->middleware(['signed', 'throttle:120,1,journey.unsubscribe.confirm']);
Route::get('/notifications/unsubscribe/{user}', [NotificationPreferencesController::class, 'unsubscribe'])->whereNumber('user')->middleware(['signed', 'throttle:30,1,notices.unsubscribe'])->name('notices.unsubscribe');
Route::post('/notifications/unsubscribe/{user}', [NotificationPreferencesController::class, 'confirmUnsubscribe'])->whereNumber('user')->middleware(['signed', 'throttle:120,1,notices.unsubscribe.confirm']);
// R-76 P2: the Earn page, the idea finder (works signed out; answers stay in the session unless saved) and the published business packs.
Route::get('/earn', [EarnController::class, 'index'])->middleware('throttle:120,1,earn')->name('earn');
Route::get('/earn/idea-finder', [EarnController::class, 'finder'])->middleware('throttle:60,1,earn.finder')->name('earn.finder');
Route::post('/earn/idea-finder', [EarnController::class, 'find'])->middleware('throttle:30,1,earn.finder')->name('earn.find');
Route::get('/earn/packs', [EarnController::class, 'packs'])->middleware('throttle:120,1,earn.packs')->name('earn.packs');
Route::get('/earn/packs/{pack:slug}', [EarnController::class, 'pack'])->middleware('throttle:120,1,earn.packs')->name('earn.pack');
// R-76 P4: Sell what you know, the partner page and a partner's link (works signed out).
Route::get('/earn/sell-a-service', [PartnerController::class, 'sell'])->middleware('throttle:60,1,earn.sell')->name('earn.sell');
Route::permanentRedirect('/earn/sell-what-you-know', '/earn/sell-a-service');
Route::get('/earn/partners', [PartnerController::class, 'index'])->middleware('throttle:60,1,earn.partners')->name('earn.partners');
Route::get('/p/{code}', [PartnerController::class, 'link'])->where('code', '[A-Za-z0-9]{4,16}')->middleware('throttle:60,1,earn.partner-link')->name('earn.partner.link');
// R-76 P5: published business models and the 30-day challenge page (both readable signed out).
Route::get('/earn/models', [CopyAndChallengeController::class, 'models'])->middleware('throttle:60,1,earn.models')->name('earn.models');
Route::get('/earn/models/{model}', [CopyAndChallengeController::class, 'model'])->whereNumber('model')->middleware('throttle:60,1,earn.models')->name('earn.model');
Route::get('/earn/challenge', [CopyAndChallengeController::class, 'challenge'])->middleware('throttle:60,1,earn.challenge')->name('earn.challenge');
// R-76 P1: the gig board. Anyone may browse open gigs; applying asks for a sign-in. 404 until the `gigs` feature is open.
Route::get('/gigs', [GigsController::class, 'index'])->middleware('throttle:120,1,gigs.index')->name('gigs.index');
Route::get('/gigs/{gig}', [GigsController::class, 'show'])->whereUuid('gig')->middleware('throttle:120,1,gigs.show')->name('gigs.show');
Route::get('/business/{team:uuid}', [BusinessProfileController::class, 'show'])->middleware('throttle:120,1,business.show')->name('business.show');
// R-63 phase 3: anyone may look at a business's appointment calendar; signing in is asked for only when they choose a time. 404 until the feature is open.
Route::get('/business/{team:uuid}/book', [BookingPublicController::class, 'show'])->middleware('throttle:60,1,business.book.view')->name('business.book');
// Files stream from one door. Signed-out visitors may open only the current branding of a business
// that chose "anyone"; for everything else they are sent to sign in, as before (R-15, R-33).
Route::get('/attachments/{attachment:uuid}/thumb', [AttachmentController::class, 'thumb'])->middleware('throttle:240,1,attachments-view')->name('attachments.thumb');
Route::get('/attachments/{attachment:uuid}', [AttachmentController::class, 'show'])->middleware('throttle:240,1,attachments-view')->name('attachments.show');
// Profile pictures (R-48): served by the app because this host's web root has no link to storage/app/public.
Route::get('/storage/profile-photos/{file}', ProfilePhotoController::class)->where('file', '[A-Za-z0-9]{1,80}\.(jpg|jpeg|png|webp)')->middleware('throttle:600,1,profile-photos')->name('profile-photos.show');
// R-54: a platform's branding image, from our own origin (kind is one of three slots; the path is never taken from the address).
Route::get('/brand/platform/{slug}/{kind}', BrandingImageController::class)->where('slug', '[a-z0-9-]{1,40}')->whereIn('kind', ['logo', 'hero', 'background'])->middleware('throttle:600,1,branding-image')->name('branding.image');
Route::get('/brand/platform/{slug}/{file}', BrandingAssetController::class)->where('slug', '[a-z0-9-]{1,40}')->where('file', '(hero|background)-(480|960|1600)\.webp|logo-on-dark\.png')->middleware('throttle:600,1,branding-image')->name('branding.asset');
Route::get('/sitemap.xml', SitemapController::class)->middleware('throttle:30,1,sitemap')->name('sitemap');

// The web manifest (R-49), with its registered content type. No session and no cookies: the answer is the same for
// everyone and is cached publicly. The content is in resources/, so no file in the web root shadows this route.
Route::get('/site.webmanifest', WebManifestController::class)->middleware('throttle:120,1,webmanifest')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, AuthenticateSession::class, EndSuspendedSession::class, ShareErrorsFromSession::class, VerifyCsrfToken::class])
    ->name('site.webmanifest');

// RFC 9116 disclosure file (R-19). The web server serves the physical copy first; this route is the
// safety net on hosts whose docroot copy lags a deploy.
Route::get('/.well-known/security.txt', function () {
    abort_unless(is_file(public_path('.well-known/security.txt')), 404);

    return response(file_get_contents(public_path('.well-known/security.txt')), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->middleware('throttle:30,1,security-txt')->name('security.txt');

// InfoDot's own copy of the platform sign-in address. It used to turn a launch code into an InfoDot session; no
// platform ever posts here (they redeem server to server), so it signs nobody in and a stale link reaches sign-in.
// "Not signing in to that platform?": drops the sign-in that was started from a platform and shows InfoDot's own page.
Route::get('/login/infodot', function (PlatformContext $context) {
    $context->forget();

    return redirect()->route('login');
})->middleware('guest')->name('login.infodot');

Route::match(['get', 'post'], '/auth/ecosystem', fn () => redirect('/login', 303)->with('status', 'We could not sign you in from that link. Please sign in below.'))
    ->withoutMiddleware(['Illuminate\Foundation\Http\Middleware\PreventRequestForgery', 'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken', 'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken'])
    ->middleware('throttle:30,1,auth-ecosystem')
    ->name('auth.ecosystem');

// R-62 phase 4: joining a company from a shareable link. The page is public (it shows only the company name); joining needs a confirmed account.
Route::get('/join/{token}', [JoinLinkController::class, 'show'])->middleware('throttle:30,1,join-view')->name('join.show');
Route::post('/join/{token}', [JoinLinkController::class, 'join'])->middleware(['auth:sanctum', 'verified', 'throttle:10,1,join-accept'])->name('join.accept');

Route::middleware(['auth:sanctum', 'verified'])->group(function () {

    // Dashboard Pages

    // -------------------------------------------------------
    // Analytics Controller
    // -------------------------------------------------------
    Route::get('/analytics', [AnalyticsController::class, 'dashboard'])->name('analytics.dashboard');

    // -------------------------------------------------------
    // Ecosystem Platform Switcher
    // -------------------------------------------------------
    // R-54: the short "Set up your business" step a new person meets between registration and a platform that is for businesses.
    Route::get('/onboarding/business', [BusinessController::class, 'show'])->name('onboarding.business');
    Route::post('/onboarding/business/website', [BusinessController::class, 'readWebsite'])->middleware('throttle:6,1,onboarding.website')->name('onboarding.business.website');
    Route::post('/onboarding/business/document', [BusinessController::class, 'readDocument'])->middleware('throttle:6,1,onboarding.document')->name('onboarding.business.document');
    Route::post('/onboarding/business', [BusinessController::class, 'store'])->middleware('throttle:10,1,onboarding.business')->name('onboarding.business.store');

    // R-59 Phase 1B: the platforms that fit what the business told us, each with the reason it was chosen.
    Route::post('/journey/steps/{stage}/skip', [JourneyStepController::class, 'skip'])->middleware('throttle:30,1,journey.skip')->name('journey.skip');
    Route::post('/journey/steps/{stage}/restore', [JourneyStepController::class, 'restore'])->middleware('throttle:30,1,journey.skip')->name('journey.restore');
    Route::get('/journey/growth', [GrowthController::class, 'dashboard'])->middleware('throttle:60,1,journey.growth')->name('journey.growth');
    Route::get('/journey/customers', [GrowthController::class, 'customers'])->middleware('throttle:60,1,journey.customers')->name('journey.customers');
    Route::get('/journey/knowledge', [KnowledgeController::class, 'index'])->name('journey.knowledge');
    Route::post('/solution/{id}/save', [KnowledgeController::class, 'toggle'])->whereNumber('id')->middleware('throttle:60,1,solutions.save')->name('solutions.save');
    Route::post('/solution/{id}/save/done', [KnowledgeController::class, 'done'])->whereNumber('id')->middleware('throttle:60,1,solutions.save.done')->name('solutions.save.done');
    Route::get('/journey/discovery', [DiscoveryController::class, 'show'])->name('journey.discovery');
    Route::post('/journey/discovery', [DiscoveryController::class, 'update'])->middleware('throttle:20,1,journey.discovery')->name('journey.discovery.update');
    Route::get('/onboarding/recommendations', [RecommendationsController::class, 'show'])->name('onboarding.recommendations');
    Route::post('/onboarding/recommendations', [RecommendationsController::class, 'update'])->middleware('throttle:20,1,onboarding.recommendations')->name('onboarding.recommendations.update');
    Route::post('/onboarding/platforms', [RecommendationsController::class, 'activate'])->middleware('throttle:10,1,onboarding.platforms')->name('onboarding.platforms.activate');

    Route::get('/referrals', [ReferralsController::class, 'show'])->middleware('throttle:60,1,referrals')->name('referrals.show');

    Route::get('/platforms', EcosystemWidget::class)->name('ecosystem.widget');
    Route::get('/open/{resource}', ResourceOpenController::class)->name('resources.open');
    // Opens a platform signed in: a page that posts a single-use token to it. The token is never in a URL.
    Route::get('/go/{platform}', PlatformLaunchController::class)->middleware('throttle:30,1,platform.launch')->name('platform.launch');
    // Why a platform did not open, and (for an owner or administrator) the button that switches a free one on (R-50).
    // R-81 Phase 3: how a company's platforms work together, and the switch to stop a pair sharing. 404 until CONNECT_ENABLED=true.
    Route::get('/connected-platforms', [ConnectedPlatformsController::class, 'index'])->name('connected-platforms.index');
    Route::post('/connected-platforms/stop', [ConnectedPlatformsController::class, 'stop'])->middleware('throttle:20,1,connected-platforms')->name('connected-platforms.stop');
    Route::post('/connected-platforms/resume', [ConnectedPlatformsController::class, 'resume'])->middleware('throttle:20,1,connected-platforms')->name('connected-platforms.resume');
    Route::get('/platforms/{platform}/access', [PlatformAccessController::class, 'show'])->name('platform.access');
    Route::post('/platforms/{platform}/activate', [PlatformAccessController::class, 'activate'])->middleware('throttle:20,1,platform.activate')->name('platform.activate');

    // R-50, the catalogue: one platform as the current company sees it, switching a free or unpriced one on and off
    // (each behind a page that says what will happen), who in the company may open it, and dismissing a suggestion.
    // Commercial readiness C8: buying and stopping a paid plan, each behind a page that says what happens. Must precede /platforms/{platform}.
    Route::get('/platforms/return/{result?}', [PlatformPlansController::class, 'returned'])->whereIn('result', ['success', 'failed'])->middleware('throttle:60,1,platforms.return')->name('platforms.return');
    Route::get('/platforms/{platform}', [PlatformCatalogueController::class, 'show'])->name('platforms.show');
    Route::get('/platforms/{platform}/buy', [PlatformPlansController::class, 'buyConfirm'])->name('platforms.buy.confirm');
    Route::post('/platforms/{platform}/buy', [PlatformPlansController::class, 'buy'])->middleware('throttle:10,1,platforms.buy')->name('platforms.buy');
    Route::get('/platforms/{platform}/stop', [PlatformPlansController::class, 'stopConfirm'])->name('platforms.stop.confirm');
    Route::post('/platforms/{platform}/stop', [PlatformPlansController::class, 'stop'])->middleware('throttle:10,1,platforms.buy')->name('platforms.stop');
    Route::get('/platforms/{platform}/switch-on', [PlatformCatalogueController::class, 'confirm'])->name('platforms.switch-on.confirm');
    Route::post('/platforms/{platform}/switch-on', [PlatformCatalogueController::class, 'switchOn'])->middleware('throttle:20,1,platforms.switch')->name('platforms.switch-on');
    Route::get('/platforms/{platform}/switch-off', [PlatformCatalogueController::class, 'confirm'])->name('platforms.switch-off.confirm');
    Route::post('/platforms/{platform}/switch-off', [PlatformCatalogueController::class, 'switchOff'])->middleware('throttle:20,1,platforms.switch')->name('platforms.switch-off');
    // Starting the one trial a priced plan offers: a page that states the end date and that nothing is charged, then the act.
    Route::get('/platforms/{platform}/trial', [PlatformCatalogueController::class, 'trialConfirm'])->name('platforms.trial.confirm');
    Route::post('/platforms/{platform}/trial', [PlatformCatalogueController::class, 'startTrial'])->middleware('throttle:20,1,platforms.switch')->name('platforms.trial');
    Route::put('/platforms/{platform}/people', [PlatformCatalogueController::class, 'people'])->middleware('throttle:30,1,platforms.people')->name('platforms.people');
    Route::post('/platforms/{platform}/recommendation/dismiss', [PlatformCatalogueController::class, 'dismiss'])->middleware('throttle:30,1,platforms.dismiss')->name('platforms.recommendation.dismiss');

    // -------------------------------------------------------
    // R-53: Team Licences. The upgrade page, the owner's actions (each behind a page that names who loses access and when) and the
    // pages Dot.Finance sends the owner back to. Nothing here activates a licence; only Finance's signed confirmation does.
    // -------------------------------------------------------
    // Commercial readiness C4: the read-only billing page, behind the billing page switch.
    Route::get('/teams/{team:uuid}/billing', [TeamBillingController::class, 'show'])->middleware('throttle:30,1,teams.billing')->name('teams.billing');
    Route::get('/teams/{team:uuid}/licences/buy', [TeamLicencesController::class, 'buy'])->name('licences.buy');
    Route::post('/teams/{team:uuid}/licences/buy', [TeamLicencesController::class, 'checkout'])->middleware('throttle:10,1,licences.checkout')->name('licences.checkout');
    Route::get('/licences/return/{result?}', [TeamLicencesController::class, 'returned'])->whereIn('result', ['success', 'failed'])->middleware('throttle:60,1,licences.return')->name('licences.return');
    Route::get('/teams/{team:uuid}/licences/{action}', [TeamLicencesController::class, 'confirm'])->whereIn('action', ['release', 'assign', 'reassign', 'reduce', 'cancel', 'close'])->name('licences.confirm');
    Route::post('/teams/{team:uuid}/licences/{action}', [TeamLicencesController::class, 'perform'])->whereIn('action', ['release', 'assign', 'reassign', 'reduce', 'cancel', 'close'])->middleware('throttle:20,1,licences.act')->name('licences.act');

    // -------------------------------------------------------
    // People: the members of the company the person is acting for
    // -------------------------------------------------------
    Route::get('/people', [PeopleController::class, 'index'])->name('people');

    // -------------------------------------------------------
    // Business identity (R-29): a company's public page, and the owner/administrator editing behind it
    // -------------------------------------------------------
    Route::get('/business/{team:uuid}/edit', [BusinessProfileController::class, 'edit'])->name('business.edit');
    // R-63 phase 3, the customer side: the confirm step and the booking itself, and the person's own bookings (a reference that is not theirs is a 404).
    Route::get('/business/{team:uuid}/book/confirm', [BookingPublicController::class, 'confirm'])->name('business.book.confirm');
    Route::post('/business/{team:uuid}/book', [BookingPublicController::class, 'store'])->middleware('throttle:10,1,business.book.store')->name('business.book.store');
    Route::get('/my-bookings', [MyBookingsController::class, 'index'])->middleware('throttle:60,1,my-bookings.index')->name('my-bookings');
    Route::get('/my-bookings/export', [MyBookingsController::class, 'export'])->middleware('throttle:10,1,my-bookings.export')->name('my-bookings.export');
    Route::get('/my-bookings/{reference}', [MyBookingsController::class, 'show'])->where('reference', '[A-Za-z0-9-]{1,40}')->middleware('throttle:60,1,my-bookings.show')->name('my-bookings.show');
    Route::post('/my-bookings/{reference}/cancel', [MyBookingsController::class, 'cancel'])->where('reference', '[A-Za-z0-9-]{1,40}')->middleware('throttle:10,1,my-bookings.cancel')->name('my-bookings.cancel');
    Route::post('/my-bookings/{reference}/reschedule', [MyBookingsController::class, 'reschedule'])->where('reference', '[A-Za-z0-9-]{1,40}')->middleware('throttle:10,1,my-bookings.reschedule')->name('my-bookings.reschedule');

    Route::get('/business/{team:uuid}/booking', [BookingSettingsController::class, 'show'])->name('business.booking.settings');
    Route::post('/business/{team:uuid}/booking', [BookingSettingsController::class, 'update'])->middleware('throttle:20,1,business.booking.settings')->name('business.booking.settings.update');

    // Booking setup (R-63 phase 2b): appointment types, providers, weekly hours and closures. Each screen is a 404 until the feature is open.
    Route::get('/business/{team:uuid}/booking/types', [BookingTypesController::class, 'index'])->name('business.booking.types');
    Route::get('/business/{team:uuid}/booking/types/new', [BookingTypesController::class, 'create'])->name('business.booking.types.create');
    Route::post('/business/{team:uuid}/booking/types', [BookingTypesController::class, 'store'])->middleware('throttle:30,1,business.booking.types.store')->name('business.booking.types.store');
    Route::get('/business/{team:uuid}/booking/types/{type}/edit', [BookingTypesController::class, 'edit'])->whereNumber('type')->name('business.booking.types.edit');
    Route::post('/business/{team:uuid}/booking/types/{type}', [BookingTypesController::class, 'update'])->whereNumber('type')->middleware('throttle:30,1,business.booking.types.update')->name('business.booking.types.update');
    Route::post('/business/{team:uuid}/booking/types/{type}/toggle', [BookingTypesController::class, 'toggle'])->whereNumber('type')->middleware('throttle:30,1,business.booking.types.toggle')->name('business.booking.types.toggle');
    Route::post('/business/{team:uuid}/booking/types/{type}/delete', [BookingTypesController::class, 'destroy'])->whereNumber('type')->middleware('throttle:20,1,business.booking.types.delete')->name('business.booking.types.delete');

    Route::get('/business/{team:uuid}/booking/providers', [BookingProvidersController::class, 'index'])->name('business.booking.providers');
    Route::post('/business/{team:uuid}/booking/providers', [BookingProvidersController::class, 'store'])->middleware('throttle:30,1,business.booking.providers.store')->name('business.booking.providers.store');
    Route::post('/business/{team:uuid}/booking/providers/{provider}', [BookingProvidersController::class, 'update'])->whereNumber('provider')->middleware('throttle:30,1,business.booking.providers.update')->name('business.booking.providers.update');
    Route::post('/business/{team:uuid}/booking/providers/{provider}/toggle', [BookingProvidersController::class, 'toggle'])->whereNumber('provider')->middleware('throttle:30,1,business.booking.providers.toggle')->name('business.booking.providers.toggle');
    Route::post('/business/{team:uuid}/booking/providers/{provider}/delete', [BookingProvidersController::class, 'destroy'])->whereNumber('provider')->middleware('throttle:20,1,business.booking.providers.delete')->name('business.booking.providers.delete');

    Route::get('/business/{team:uuid}/booking/hours', [BookingHoursController::class, 'business'])->name('business.booking.hours');
    Route::post('/business/{team:uuid}/booking/hours', [BookingHoursController::class, 'updateBusiness'])->middleware('throttle:20,1,business.booking.hours.update')->name('business.booking.hours.update');
    Route::get('/business/{team:uuid}/booking/providers/{provider}/hours', [BookingHoursController::class, 'provider'])->whereNumber('provider')->name('business.booking.providers.hours');
    Route::post('/business/{team:uuid}/booking/providers/{provider}/hours', [BookingHoursController::class, 'updateProvider'])->whereNumber('provider')->middleware('throttle:20,1,business.booking.providers.hours.update')->name('business.booking.providers.hours.update');

    Route::get('/business/{team:uuid}/booking/closures', [BookingClosuresController::class, 'index'])->name('business.booking.closures');
    Route::post('/business/{team:uuid}/booking/closures', [BookingClosuresController::class, 'store'])->middleware('throttle:30,1,business.booking.closures.store')->name('business.booking.closures.store');
    Route::post('/business/{team:uuid}/booking/closures/{closure}/delete', [BookingClosuresController::class, 'destroy'])->whereNumber('closure')->middleware('throttle:30,1,business.booking.closures.delete')->name('business.booking.closures.delete');

    // R-63 phase 4: the business's appointments (lists, calendar, one appointment and what is done to it). 404 until the feature is open.
    Route::get('/business/{team:uuid}/appointments', [BusinessAppointmentsController::class, 'requests'])->middleware('throttle:60,1,business.appointments.read')->name('business.appointments');
    Route::get('/business/{team:uuid}/appointments/upcoming', [BusinessAppointmentsController::class, 'upcoming'])->middleware('throttle:60,1,business.appointments.read')->name('business.appointments.upcoming');
    Route::get('/business/{team:uuid}/appointments/past', [BusinessAppointmentsController::class, 'past'])->middleware('throttle:60,1,business.appointments.read')->name('business.appointments.past');
    Route::get('/business/{team:uuid}/appointments/calendar', [BusinessAppointmentsController::class, 'calendar'])->middleware('throttle:60,1,business.appointments.read')->name('business.appointments.calendar');
    Route::get('/business/{team:uuid}/appointments/reports', [BookingReportsController::class, 'show'])->middleware('throttle:60,1,business.booking.reports')->name('business.booking.reports');
    Route::get('/business/{team:uuid}/appointments/reports/export', [BookingReportsController::class, 'export'])->middleware('throttle:6,1,business.booking.export')->name('business.booking.reports.export');
    Route::get('/business/{team:uuid}/appointments/{booking}', [BusinessAppointmentsController::class, 'show'])->whereNumber('booking')->middleware('throttle:60,1,business.appointments.read')->name('business.appointments.show');
    Route::post('/business/{team:uuid}/appointments/{booking}/accept', [BusinessAppointmentsController::class, 'accept'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.accept')->name('business.appointments.accept');
    Route::post('/business/{team:uuid}/appointments/{booking}/reject', [BusinessAppointmentsController::class, 'reject'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.reject')->name('business.appointments.reject');
    Route::post('/business/{team:uuid}/appointments/{booking}/cancel', [BusinessAppointmentsController::class, 'cancel'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.cancel')->name('business.appointments.cancel');
    Route::post('/business/{team:uuid}/appointments/{booking}/complete', [BusinessAppointmentsController::class, 'complete'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.complete')->name('business.appointments.complete');
    Route::post('/business/{team:uuid}/appointments/{booking}/no-show', [BusinessAppointmentsController::class, 'noShow'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.no_show')->name('business.appointments.no_show');
    Route::post('/business/{team:uuid}/appointments/{booking}/reschedule', [BusinessAppointmentsController::class, 'reschedule'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.reschedule')->name('business.appointments.reschedule');
    Route::post('/business/{team:uuid}/appointments/{booking}/assign', [BusinessAppointmentsController::class, 'assign'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.assign')->name('business.appointments.assign');
    Route::post('/business/{team:uuid}/appointments/{booking}/note', [BusinessAppointmentsController::class, 'note'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.note')->name('business.appointments.note');
    Route::post('/business/{team:uuid}/appointments/{booking}/decline-reschedule', [BusinessAppointmentsController::class, 'declineReschedule'])->whereNumber('booking')->middleware('throttle:30,1,business.appointments.decline_reschedule')->name('business.appointments.decline_reschedule');

    // What a website or social profile field will be saved as (data capture): the page asks, the server answers, nothing is stored.
    Route::post('/capture/preview', CapturePreviewController::class)->middleware('throttle:60,1,capture.preview')->name('capture.preview');

    Route::post('/business/{team:uuid}/profile', [BusinessProfileController::class, 'update'])->middleware('throttle:20,1,business.profile')->name('business.update');
    Route::post('/business/{team:uuid}/directory', [BusinessProfileController::class, 'updateDirectory'])->middleware('throttle:20,1,business.directory')->name('business.directory');
    // Collections, featured requests and insights (R-33 Phase 4b).
    Route::get('/collections', [BusinessCollectionController::class, 'index'])->name('collections');
    Route::get('/collections/{collection}', [BusinessCollectionController::class, 'show'])->whereNumber('collection')->name('collections.show');
    Route::post('/collections/{collection}', [BusinessCollectionController::class, 'update'])->whereNumber('collection')->middleware('throttle:30,1,collections.update')->name('collections.update');
    Route::delete('/collections/{collection}', [BusinessCollectionController::class, 'destroy'])->whereNumber('collection')->middleware('throttle:30,1,collections.destroy')->name('collections.destroy');
    Route::delete('/collections/{collection}/items/{item}', [BusinessCollectionController::class, 'remove'])->whereNumber(['collection', 'item'])->middleware('throttle:60,1,collections.remove')->name('collections.remove');
    Route::post('/business/{team:uuid}/save', [BusinessCollectionController::class, 'save'])->middleware('throttle:60,1,collections.save')->name('business.save');
    Route::post('/business/{team:uuid}/feature', [BusinessFeatureController::class, 'request'])->middleware('throttle:5,60,business.feature')->name('business.feature');
    Route::get('/business/{team:uuid}/insights', [BusinessInsightsController::class, 'show'])->name('business.insights');

    // Dot.Brains: ask about the business, behind the brains_ask switch and the Brains pilot list.
    Route::get('/business/{team:uuid}/ask', [BusinessAskController::class, 'show'])->name('business.ask');
    Route::post('/business/{team:uuid}/ask/token', [BusinessAskController::class, 'token'])->middleware('throttle:30,1,business.ask.token')->name('business.ask.token');

    // Business workspace, W3: the company's activity.
    Route::get('/business/{team:uuid}/activity', [CompanyActivityController::class, 'show'])->middleware('throttle:60,1,business.activity')->name('business.activity');

    // Business journey, Phase C1: the setup check, behind the journey desk switch.
    Route::prefix('/business/{team:uuid}/journey')->name('business.journey')->group(function () {
        Route::get('/setup', [JourneySetupController::class, 'show'])->name('.setup');
        // Business workspace, W2: where the business stands.
        Route::get('/progress', [JourneyProgressController::class, 'show'])->middleware('throttle:60,1,business.journey.progress')->name('.progress');
        Route::post('/setup/employs', [JourneySetupController::class, 'employs'])->middleware('throttle:30,1,business.journey.write')->name('.setup.employs');
        Route::post('/setup/level', [JourneySetupController::class, 'chooseLevel'])->middleware('throttle:30,1,business.journey.write')->name('.setup.level');
        Route::post('/templates/{template}/start', [JourneyDeskController::class, 'start'])->middleware('throttle:10,1,business.processes.write')->name('.start');
        Route::post('/setup/levels/{level}', [JourneySetupController::class, 'answer'])->whereNumber('level')->middleware('throttle:30,1,business.journey.write')->name('.setup.answer');
    });

    // Knowledge to execution, Phase 1: a business's processes, their versions and the runs that follow them.
    // Business journey, Phase E: goals, behind the journey goals switch.
    Route::prefix('/business/{team:uuid}/goals')->name('business.goals')->controller(BusinessGoalController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/new', 'create')->name('.create');
        Route::post('/', 'store')->middleware('throttle:20,1,business.goals.write')->name('.store');
        Route::get('/{goal}', 'show')->name('.show');
        Route::post('/{goal}', 'update')->middleware('throttle:30,1,business.goals.write')->name('.update');
        Route::post('/{goal}/processes', 'link')->middleware('throttle:30,1,business.goals.write')->name('.link');
        Route::post('/{goal}/figures', 'record')->middleware('throttle:60,1,business.goals.write')->name('.record');
        Route::post('/{goal}/close', 'close')->middleware('throttle:20,1,business.goals.write')->name('.close');
        Route::post('/{goal}/reopen', 'reopen')->middleware('throttle:20,1,business.goals.write')->name('.reopen');
    });

    Route::prefix('/business/{team:uuid}/processes')->name('business.processes')->group(function () {
        Route::get('/', [BusinessProcessController::class, 'index']);
        Route::get('/new', [BusinessProcessController::class, 'create'])->name('.create');
        Route::post('/', [BusinessProcessController::class, 'store'])->middleware('throttle:20,1,business.processes.write')->name('.store');
        Route::get('/my-steps', [ProcessRunController::class, 'mine'])->name('.mine');
        // Phase 2: the template library, before /{process} so its paths are never read as a process.
        Route::get('/templates', [ProcessTemplateController::class, 'index'])->name('.templates');
        Route::get('/templates/{template}', [ProcessTemplateController::class, 'show'])->name('.template');
        Route::post('/templates/{template}/use', [ProcessTemplateController::class, 'use'])->middleware('throttle:10,1,business.processes.write')->name('.template.use');
        // Business journey, Phase F: how the processes run, behind the process insights switch.
        Route::get('/insights', [ProcessInsightsController::class, 'show'])->middleware('throttle:30,1,business.processes.insights')->name('.insights');
        Route::get('/runs/{run}', [ProcessRunController::class, 'show'])->name('.run');
        Route::post('/runs/{run}/cancel', [ProcessRunController::class, 'cancel'])->middleware('throttle:30,1,business.processes.run')->name('.run.cancel');
        Route::post('/runs/{run}/steps/{step}/done', [ProcessRunController::class, 'tick'])->whereNumber('step')->middleware('throttle:60,1,business.processes.run')->name('.step.done');
        Route::post('/runs/{run}/steps/{step}/reopen', [ProcessRunController::class, 'reopen'])->whereNumber('step')->middleware('throttle:60,1,business.processes.run')->name('.step.reopen');
        Route::post('/runs/{run}/steps/{step}/not-applicable', [ProcessRunController::class, 'notApplicable'])->whereNumber('step')->middleware('throttle:60,1,business.processes.run')->name('.step.not-applicable');
        Route::post('/runs/{run}/steps/{step}/sign-off', [ProcessRunController::class, 'askSignOff'])->whereNumber('step')->middleware('throttle:60,1,business.processes.run')->name('.step.sign-off');
        Route::post('/runs/{run}/steps/{step}/hold', [ProcessRunController::class, 'hold'])->whereNumber('step')->middleware('throttle:60,1,business.processes.run')->name('.step.hold');
        Route::post('/runs/{run}/steps/{step}/release', [ProcessRunController::class, 'release'])->whereNumber('step')->middleware('throttle:60,1,business.processes.run')->name('.step.release');
        Route::post('/runs/{run}/steps/{step}/assign', [ProcessRunController::class, 'assign'])->whereNumber('step')->middleware('throttle:60,1,business.processes.run')->name('.step.assign');
        Route::get('/{process}', [BusinessProcessController::class, 'show'])->name('.show');
        Route::get('/{process}/versions/{number}', [BusinessProcessController::class, 'version'])->whereNumber('number')->name('.version');
        Route::get('/{process}/draft', [BusinessProcessController::class, 'draft'])->name('.draft');
        Route::post('/{process}/draft', [BusinessProcessController::class, 'saveDraft'])->middleware('throttle:30,1,business.processes.write')->name('.draft.save');
        Route::delete('/{process}/draft', [BusinessProcessController::class, 'discard'])->middleware('throttle:20,1,business.processes.write')->name('.draft.discard');
        Route::post('/{process}/draft/start', [BusinessProcessController::class, 'startVersion'])->middleware('throttle:20,1,business.processes.write')->name('.draft.start');
        Route::post('/{process}/draft/submit', [BusinessProcessController::class, 'submit'])->middleware('throttle:20,1,business.processes.write')->name('.draft.submit');
        Route::post('/{process}/draft/approve', [BusinessProcessController::class, 'approve'])->middleware('throttle:20,1,business.processes.write')->name('.draft.approve');
        Route::post('/{process}/retire', [BusinessProcessController::class, 'retire'])->middleware('throttle:20,1,business.processes.write')->name('.retire');
        Route::post('/{process}/restore', [BusinessProcessController::class, 'restore'])->middleware('throttle:20,1,business.processes.write')->name('.restore');
        Route::post('/{process}/settings', [BusinessProcessController::class, 'settings'])->middleware('throttle:20,1,business.processes.write')->name('.settings');
        Route::post('/{process}/reviewed', [BusinessProcessController::class, 'reviewed'])->middleware('throttle:20,1,business.processes.write')->name('.reviewed');
        Route::post('/{process}/document', [BusinessProcessController::class, 'saveDocument'])->middleware('throttle:10,1,business.processes.write')->name('.document');
        Route::post('/{process}/form', [BusinessProcessController::class, 'linkForm'])->middleware('throttle:10,1,business.processes.write')->name('.form');
        Route::delete('/{process}/form', [BusinessProcessController::class, 'unlinkForm'])->middleware('throttle:10,1,business.processes.write')->name('.form.unlink');
        Route::post('/{process}/runs', [ProcessRunController::class, 'start'])->middleware('throttle:20,1,business.processes.run')->name('.runs.start');
    });
    Route::post('/solutions/{solution}/make-process', [BusinessProcessController::class, 'fromSolution'])->whereNumber('solution')->middleware('throttle:10,1,business.processes.write')->name('solutions.make-process');
    Route::post('/moderation/trust/features/{feature}/{decision}', [BusinessFeatureController::class, 'decide'])->whereNumber('feature')->whereIn('decision', ['grant', 'decline', 'end'])->middleware(['moderator', 'throttle:30,1,moderation.feature'])->name('moderation.trust.feature');

    // Reports about a business, and the business's own standing and appeals (R-33 Phase 4a).
    Route::get('/business/{team:uuid}/report', [BusinessReportController::class, 'create'])->name('business.report');
    Route::post('/business/{team:uuid}/report', [BusinessReportController::class, 'store'])->middleware('throttle:5,1,business.report')->name('business.report.store');
    Route::get('/business/{team:uuid}/standing', [BusinessStandingController::class, 'show'])->name('business.standing');
    Route::post('/business/{team:uuid}/appeals', [BusinessStandingController::class, 'appeal'])->middleware('throttle:5,60,business.appeal')->name('business.appeal');

    // The InfoDot Inbox (R-33 Phase 3): the customer's enquiries, and each business's inbox.
    Route::get('/business/{team:uuid}/message', [EnquiryController::class, 'create'])->name('business.message');
    Route::post('/business/{team:uuid}/message', [EnquiryController::class, 'store'])->middleware('throttle:6,1,enquiry.start')->name('business.message.store');
    // R-66 phase 3: a dated appointment request to a business with no published calendar, answered from its inbox.
    Route::get('/business/{team:uuid}/request-appointment', [AppointmentRequestController::class, 'create'])->name('business.appointment-request');
    Route::post('/business/{team:uuid}/request-appointment', [AppointmentRequestController::class, 'store'])->middleware('throttle:6,1,enquiry.start')->name('business.appointment-request.store');
    Route::post('/business/{team:uuid}/inbox/{enquiry:uuid}/appointment', [AppointmentRequestController::class, 'decide'])->middleware('throttle:30,1,enquiry.update')->name('business.inbox.appointment');
    Route::get('/inbox', [EnquiryController::class, 'index'])->name('inbox');
    Route::get('/inbox/{enquiry:uuid}', [EnquiryController::class, 'show'])->name('inbox.show');
    Route::post('/inbox/{enquiry:uuid}/reply', [EnquiryController::class, 'reply'])->middleware('throttle:20,1,enquiry.reply')->name('inbox.reply');
    Route::prefix('/business/{team:uuid}/inbox')->name('business.inbox')->controller(BusinessInboxController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/{enquiry:uuid}', 'show')->name('.show');
        Route::post('/{enquiry:uuid}/reply', 'reply')->middleware('throttle:30,1,enquiry.business.reply')->name('.reply');
        Route::post('/{enquiry:uuid}', 'update')->middleware('throttle:30,1,enquiry.update')->name('.update');
        Route::post('/{enquiry:uuid}/block', 'block')->middleware('throttle:10,1,enquiry.block')->name('.block');
    });

    // What the business shows on its page (R-33 Phase 2): offerings, portfolio, locations, announcements, brochures.
    Route::prefix('/business/{team:uuid}')->name('business.')->controller(BusinessShowcaseController::class)->middleware('throttle:60,1,business.showcase')->group(function () {
        Route::post('/services', 'storeService')->name('services.store');
        Route::post('/services/{service}', 'updateService')->whereNumber('service')->name('services.update');
        Route::delete('/services/{service}', 'destroyService')->whereNumber('service')->name('services.destroy');
        Route::post('/projects', 'storeProject')->name('projects.store');
        Route::post('/projects/{project}', 'updateProject')->whereNumber('project')->name('projects.update');
        Route::delete('/projects/{project}', 'destroyProject')->whereNumber('project')->name('projects.destroy');
        Route::post('/locations', 'storeLocation')->name('locations.store');
        Route::post('/locations/{location}', 'updateLocation')->whereNumber('location')->name('locations.update');
        Route::delete('/locations/{location}', 'destroyLocation')->whereNumber('location')->name('locations.destroy');
        Route::post('/announcements', 'storeAnnouncement')->name('announcements.store');
        Route::post('/announcements/{announcement}/withdraw', 'withdrawAnnouncement')->whereNumber('announcement')->name('announcements.withdraw');
        Route::post('/brochures', 'storeBrochure')->name('brochures.store');
        Route::delete('/pictures/{attachment:uuid}', 'removePicture')->name('pictures.remove');
    });
    Route::post('/business/{team:uuid}/media', [BusinessProfileController::class, 'storeMedia'])->middleware('throttle:30,1,business.media')->name('business.media');
    Route::delete('/business/{team:uuid}/media/{attachment:uuid}', [BusinessProfileController::class, 'removeMedia'])->middleware('throttle:30,1,business.media.remove')->name('business.media.remove');

    // Business verification (R-29 Part B): the business's side, then the reviewer desk.
    Route::prefix('/business/{team:uuid}/verification')->name('business.verification')->controller(BusinessVerificationController::class)->group(function () {
        Route::get('/', 'show');
        Route::post('/', 'store')->middleware('throttle:5,60,business.verify.apply')->name('.store');
        Route::post('/evidence', 'addEvidence')->middleware('throttle:20,60,business.verify.evidence')->name('.evidence');
        Route::post('/resubmit', 'resubmit')->middleware('throttle:10,60,business.verify.resubmit')->name('.resubmit');
        Route::post('/withdraw', 'withdraw')->middleware('throttle:10,60,business.verify.withdraw')->name('.withdraw');
        Route::post('/email', 'sendCode')->middleware('throttle:5,60,business.verify.code')->name('.code');
        Route::post('/email/confirm', 'confirmCode')->middleware('throttle:10,15,business.verify.confirm')->name('.confirm');
    });
    Route::post('/business/{team:uuid}/relationships', [BusinessRelationshipController::class, 'claim'])->middleware('throttle:10,60,business.relationship.claim')->name('business.relationships.claim');
    Route::post('/business/{team:uuid}/relationships/{relationship}/{decision}', [BusinessRelationshipController::class, 'decide'])->whereNumber('relationship')->whereIn('decision', ['confirm', 'decline'])->middleware('throttle:30,1,business.relationship.decide')->name('business.relationships.decide');
    Route::delete('/business/{team:uuid}/relationships/{relationship}', [BusinessRelationshipController::class, 'end'])->whereNumber('relationship')->middleware('throttle:30,1,business.relationship.end')->name('business.relationships.end');
    // Business trust (R-33 Phase 4a / R-29 Part D): reports, investigations, appeals.
    Route::prefix('/moderation/trust')->name('moderation.trust')->middleware('moderator')->controller(BusinessTrustDeskController::class)->group(function () {
        Route::get('/', 'index')->middleware('throttle:60,1,moderation.trust');
        Route::get('/reports/{report}', 'report')->whereNumber('report')->middleware('throttle:60,1,moderation.trust.view')->name('.report');
        Route::post('/reports/{report}/{outcome}', 'resolveReport')->whereNumber('report')->whereIn('outcome', ['dismiss', 'action', 'link'])->middleware('throttle:30,1,moderation.trust.act')->name('.report.resolve');
        Route::post('/investigations', 'openInvestigation')->middleware('throttle:30,1,moderation.trust.act')->name('.open');
        Route::get('/investigations/{investigation}', 'investigation')->whereNumber('investigation')->middleware('throttle:60,1,moderation.trust.view')->name('.investigation');
        Route::post('/investigations/{investigation}/{action}', 'act')->whereNumber('investigation')->whereIn('action', ['note', 'message', 'restrict', 'lift', 'conclude'])->middleware('throttle:30,1,moderation.trust.act')->name('.act');
        Route::get('/appeals/{appeal}', 'appeal')->whereNumber('appeal')->middleware('throttle:60,1,moderation.trust.view')->name('.appeal');
        Route::post('/appeals/{appeal}/{decision}', 'decideAppeal')->whereNumber('appeal')->whereIn('decision', ['uphold', 'deny'])->middleware('throttle:30,1,moderation.trust.act')->name('.appeal.decide');
    });
    Route::get('/moderation/identity', [IdentityDeskController::class, 'index'])->middleware(['moderator', 'throttle:60,1,moderation.identity'])->name('moderation.identity');
    Route::get('/moderation/identity/{conflict}', [IdentityDeskController::class, 'show'])->whereNumber('conflict')->middleware(['moderator', 'throttle:60,1,moderation.identity.show'])->name('moderation.identity.show');
    Route::post('/moderation/identity/{conflict}/{action}', [IdentityDeskController::class, 'resolve'])->whereNumber('conflict')->whereIn('action', ['dismiss', 'relate', 'escalate'])->middleware(['moderator', 'throttle:60,1,moderation.identity.resolve'])->name('moderation.identity.resolve');
    // The accounts desk (R-49): find a person, read their suspension trail, suspend or restore.
    Route::prefix('/moderation/accounts')->name('moderation.accounts')->middleware('moderator')->controller(AccountsDeskController::class)->group(function () {
        Route::get('/', 'index')->middleware('throttle:60,1,moderation.accounts');
        Route::get('/{user}', 'show')->whereNumber('user')->middleware('throttle:60,1,moderation.accounts.show')->name('.show');
        Route::post('/{user}/suspend', 'suspend')->whereNumber('user')->middleware('throttle:20,1,moderation.accounts.act')->name('.suspend');
        Route::post('/{user}/restore', 'restore')->whereNumber('user')->middleware('throttle:20,1,moderation.accounts.act')->name('.restore');
    });
    Route::get('/moderation/verifications', [VerificationDeskController::class, 'index'])->middleware(['moderator', 'throttle:60,1,moderation.verifications'])->name('moderation.verifications');
    Route::get('/moderation/verifications/{verification}', [VerificationDeskController::class, 'show'])->whereNumber('verification')->middleware(['moderator', 'throttle:60,1,moderation.verification'])->name('moderation.verifications.show');
    Route::post('/moderation/verifications/{verification}/{action}', [VerificationDeskController::class, 'decide'])->whereNumber('verification')
        ->whereIn('action', ['review', 'info', 'approve', 'reject', 'reconfirm', 'suspend', 'reinstate', 'revoke'])
        ->middleware(['moderator', 'throttle:60,1,moderation.verification.decide'])->name('moderation.verifications.decide');

    // -------------------------------------------------------
    // Composer lookups (R-16): @mention autocomplete and the recommend-a-solution picker
    // -------------------------------------------------------
    Route::get('/mentions/search', [PickerController::class, 'mentions'])->middleware('throttle:60,1,mentions-search')->name('mentions.search');
    Route::get('/solutions/picker', [PickerController::class, 'solutions'])->middleware('throttle:60,1,solutions-picker')->name('solutions.picker');
    Route::post('/knowledge/similar', [PickerController::class, 'similar'])->middleware('throttle:30,1,knowledge-similar')->name('knowledge.similar');

    // -------------------------------------------------------
    // Attachments (R-15): uploads for questions, solutions, answers and comments, and the only door to the files
    // -------------------------------------------------------
    Route::post('/attachments', [AttachmentController::class, 'store'])->middleware(['throttle:30,1,attachments-upload', ExplainFailedUpload::class])->name('attachments.store');
    Route::delete('/attachments/{attachment:uuid}', [AttachmentController::class, 'destroy'])->middleware('throttle:60,1,attachments-destroy')->name('attachments.destroy');

    // // -------------------------------------------------------
    // Solutions Controller
    // -------------------------------------------------------
    Route::get('/solutions', 'App\Http\Controllers\Solutions\SolutionsController@index')->name('solutions');
    Route::get('/solution/create', 'App\Http\Controllers\Solutions\SolutionsController@create')->name('add');
    Route::post('/solution/add', 'App\Http\Controllers\Solutions\SolutionsController@add_solution')->middleware('throttle:10,1,solutions-add')->name('solutions.add');

    // -------------------------------------------------------
    // Question Controller
    // -------------------------------------------------------
    Route::get('/questions', 'App\Http\Controllers\Questions\QuestionsController@index')->name('questions');
    Route::get('/questions/ask', 'App\Http\Controllers\Questions\QuestionsController@seek')->name('seek');
    Route::post('/questions/add', 'App\Http\Controllers\Questions\QuestionsController@add_question')->middleware('throttle:10,1,questions.add')->name('questions.add');
    // Authors edit, withdraw and bring back their own question, answer or solution; the rules and InfoDot's last say are in AuthorContent (R-79 INF-FUN-001).
    Route::prefix('/content/{kind}/{id}')->whereIn('kind', ['question', 'answer', 'solution'])->whereNumber('id')->controller(AuthorContentController::class)->middleware('throttle:30,1,author-content')->group(function () {
        Route::get('/edit', 'edit')->name('content.edit');
        Route::put('/', 'update')->name('content.update');
        Route::post('/withdraw', 'withdraw')->name('content.withdraw');
        Route::post('/reinstate', 'reinstate')->name('content.reinstate');
    });
    Route::post('/question/{qid}/topics', [TopicAssignmentController::class, 'question'])->whereNumber('qid')->middleware(['moderator', 'throttle:30,1,questions.topics'])->name('questions.topics');
    Route::post('/solution/{id}/topics', [TopicAssignmentController::class, 'solution'])->whereNumber('id')->middleware(['moderator', 'throttle:30,1,solutions.topics'])->name('solutions.topics');

    // -------------------------------------------------------
    // Topics: browse questions and solutions by subject
    // -------------------------------------------------------
    Route::get('/topics', [TopicsController::class, 'index'])->name('topics');
    Route::get('/topics/{topic}', [TopicsController::class, 'show'])->name('topics.show');

    // -------------------------------------------------------
    // Verified library: answers and solutions moderators have adopted. Read live from the source.
    // -------------------------------------------------------
    Route::get('/library', [LibraryController::class, 'index'])->name('library');

    // -------------------------------------------------------
    // Profile Controller
    // -------------------------------------------------------
    Route::get('/user/profile/edit', 'App\Http\Controllers\PagesController@edit')->name('profile.edit');
    // Jetstream's own account address. Its route name (profile.show) is used here for the public page below, so the
    // old address goes to the account page instead of rendering that page's view without a person.
    Route::redirect('/user/profile', '/user/profile/edit');
    Route::get('/user/profile/{id}', 'App\Http\Controllers\PagesController@show')->name('profile.show');
    // Whether other people may see the signed-in person's achievements and public contributions. Always their own row.
    Route::post('/user/profile/achievements-visibility', [AchievementsController::class, 'updateVisibility'])->middleware('throttle:20,1,profile.achievements-visibility')->name('profile.achievements-visibility');
    // Whether the person's specialist badges are shown (public unless they hide them). Always their own row.
    Route::post('/user/profile/badges-visibility', [AchievementsController::class, 'updateBadges'])->middleware('throttle:20,1,profile.badges-visibility')->name('profile.badges-visibility');

    // Knowledge reputation: private progress (404 unless REPUTATION_ENABLED). Appeals are answered by moderators.
    Route::get('/progress', [ReputationController::class, 'show'])->middleware('throttle:60,1,reputation')->name('reputation');
    Route::post('/progress/preference', [ReputationController::class, 'preference'])->middleware('throttle:10,1,reputation.preference')->name('reputation.preference');
    Route::get('/progress/export', [ReputationController::class, 'export'])->middleware('throttle:10,1,reputation.export')->name('reputation.export');
    Route::post('/progress/appeal', [ReputationController::class, 'appeal'])->middleware('throttle:10,1,reputation.appeal')->name('reputation.appeal');
    Route::get('/moderation/reputation', [ReputationController::class, 'appeals'])->middleware(['moderator', 'throttle:30,1,moderation.reputation'])->name('moderation.reputation');
    Route::post('/moderation/reputation/{appeal}', [ReputationController::class, 'resolve'])->whereNumber('appeal')->middleware(['moderator', 'throttle:30,1,moderation.reputation.resolve'])->name('moderation.reputation.resolve');
    // Advisory ring flags (accounts accepting each other's answers). Moderators only; the people in a flag are not told.
    Route::get('/moderation/rings', [ReputationRingsController::class, 'index'])->middleware(['moderator', 'throttle:30,1,moderation.rings'])->name('moderation.rings');
    Route::post('/moderation/rings/{flag}', [ReputationRingsController::class, 'review'])->whereNumber('flag')->middleware(['moderator', 'throttle:30,1,moderation.rings.review'])->name('moderation.rings.review');
    // Free seminars: any verified person may host one; the host's own join link is shown only to registered people in the window.
    Route::get('/seminars', [SeminarsController::class, 'index'])->name('seminars');
    Route::get('/seminars/payouts', [SeminarPayoutsController::class, 'index'])->middleware('throttle:30,1,seminars.payouts')->name('seminars.payouts');
    Route::post('/seminars/payouts', [SeminarPayoutsController::class, 'store'])->middleware(['not-demo', 'throttle:5,1,seminars.payouts.store'])->name('seminars.payouts.store');
    Route::post('/seminars/payouts/agreement', [SeminarPayoutsController::class, 'agreement'])->middleware(['not-demo', 'throttle:10,1,seminar-agreement'])->name('seminars.payouts.agreement');
    Route::post('/seminars/payouts/seller', [SeminarPayoutsController::class, 'seller'])->middleware(['not-demo', 'throttle:10,1,seminars.payouts.seller'])->name('seminars.payouts.seller');
    Route::get('/seminars/invoices', [SeminarInvoicesController::class, 'index'])->middleware('throttle:30,1,seminars.invoices')->name('seminars.invoices');
    Route::get('/seminars/invoices/{invoice}', [SeminarInvoicesController::class, 'show'])->whereNumber('invoice')->middleware('throttle:30,1,seminars.invoice')->name('seminars.invoice');
    Route::get('/moderation/seminar-payments', [SeminarPaymentsModerationController::class, 'index'])->middleware(['moderator', 'throttle:30,1,moderation.seminar-payments'])->name('moderation.seminar-payments');
    Route::get('/seminars/link-check', [SeminarsController::class, 'linkCheck'])->middleware('throttle:20,1,seminar-link-check')->name('seminars.link-check');
    Route::get('/seminars/new', [SeminarsController::class, 'create'])->name('seminars.create');
    Route::post('/seminars', [SeminarsController::class, 'store'])->middleware('throttle:10,1,seminars.store')->name('seminars.store');
    Route::get('/seminars/{seminar}', [SeminarsController::class, 'show'])->whereNumber('seminar')->name('seminars.show');
    Route::get('/seminars/{seminar}/edit', [SeminarsController::class, 'edit'])->whereNumber('seminar')->name('seminars.edit');
    Route::put('/seminars/{seminar}', [SeminarsController::class, 'update'])->whereNumber('seminar')->middleware('throttle:20,1,seminars.update')->name('seminars.update');
    Route::post('/seminars/{seminar}/cancel', [SeminarsController::class, 'cancel'])->whereNumber('seminar')->middleware('throttle:10,1,seminars.cancel')->name('seminars.cancel');
    Route::post('/seminars/{seminar}/register', [SeminarsController::class, 'register'])->whereNumber('seminar')->middleware('throttle:30,1,seminars.register')->name('seminars.register');
    Route::post('/seminars/{seminar}/unregister', [SeminarsController::class, 'unregister'])->whereNumber('seminar')->middleware('throttle:30,1,seminars.unregister')->name('seminars.unregister');
    Route::post('/seminars/{seminar}/join', [SeminarsController::class, 'join'])->whereNumber('seminar')->middleware('throttle:30,1,seminars.join')->name('seminars.join');
    Route::post('/seminars/{seminar}/attendance/{person}', [SeminarsController::class, 'attendance'])->whereNumber(['seminar', 'person'])->middleware('throttle:60,1,seminars.attendance')->name('seminars.attendance');
    Route::post('/seminars/{seminar}/refund/{person}', [SeminarsController::class, 'refund'])->whereNumber(['seminar', 'person'])->middleware('throttle:20,1,seminars.refund')->name('seminars.refund');
    Route::get('/seminars/{seminar}/receipt', [SeminarsController::class, 'receipt'])->whereNumber('seminar')->middleware('throttle:30,1,seminars.receipt')->name('seminars.receipt');
    Route::get('/seminars/{seminar}/room', [SeminarRoomController::class, 'show'])->whereNumber('seminar')->middleware('throttle:30,1,seminars.room')->name('seminars.room');
    Route::post('/seminars/{seminar}/room/token', [SeminarRoomController::class, 'token'])->whereNumber('seminar')->middleware('throttle:30,1,seminars.room.token')->name('seminars.room.token');
    Route::post('/seminars/{seminar}/room/remove/{person}', [SeminarRoomController::class, 'remove'])->whereNumber(['seminar', 'person'])->middleware('throttle:30,1,seminars.room.remove')->name('seminars.room.remove');
    Route::post('/seminars/p2p/speedtest', [SeminarP2pController::class, 'speedtest'])->middleware('throttle:12,1,p2p-speedtest')->name('seminars.p2p.speedtest');
    Route::get('/seminars/p2p/plan', [SeminarP2pController::class, 'plan'])->middleware('throttle:30,1,p2p-plan')->name('seminars.p2p.plan');
    Route::get('/seminars/{seminar}/small-room', [SeminarP2pController::class, 'show'])->whereNumber('seminar')->middleware('throttle:30,1,p2p-show')->name('seminars.p2p');
    Route::post('/seminars/{seminar}/p2p/join', [SeminarP2pController::class, 'join'])->whereNumber('seminar')->middleware('throttle:30,1,p2p-join')->name('seminars.p2p.join');
    Route::post('/seminars/{seminar}/p2p/poll', [SeminarP2pController::class, 'poll'])->whereNumber('seminar')->middleware('throttle:150,1,p2p-poll')->name('seminars.p2p.poll');
    Route::post('/seminars/{seminar}/p2p/signal', [SeminarP2pController::class, 'signal'])->whereNumber('seminar')->middleware('throttle:240,1,p2p-signal')->name('seminars.p2p.signal');
    Route::post('/seminars/{seminar}/p2p/ready', [SeminarP2pController::class, 'ready'])->whereNumber('seminar')->middleware('throttle:30,1,p2p-ready')->name('seminars.p2p.ready');
    Route::post('/seminars/{seminar}/p2p/report', [SeminarP2pController::class, 'report'])->whereNumber('seminar')->middleware('throttle:30,1,p2p-report')->name('seminars.p2p.report');
    Route::post('/seminars/{seminar}/p2p/leave', [SeminarP2pController::class, 'leave'])->whereNumber('seminar')->middleware('throttle:30,1,p2p-leave')->name('seminars.p2p.leave');
    Route::post('/seminars/{seminar}/p2p/chat', [SeminarP2pController::class, 'chat'])->whereNumber('seminar')->middleware('throttle:30,1,p2p-chat')->name('seminars.p2p.chat');
    Route::post('/seminars/{seminar}/p2p/remove/{person}', [SeminarP2pController::class, 'remove'])->whereNumber(['seminar', 'person'])->middleware('throttle:30,1,p2p-remove')->name('seminars.p2p.remove');
    Route::post('/seminars/{seminar}/report-link', [SeminarsController::class, 'reportLink'])->whereNumber('seminar')->middleware('throttle:10,1,seminar-report-link')->name('seminars.report-link');
    Route::post('/seminars/{seminar}/report', [SeminarsController::class, 'report'])->whereNumber('seminar')->middleware('throttle:10,1,seminar-report')->name('seminars.report');
    Route::get('/moderation/seminars', [SeminarModerationController::class, 'index'])->middleware(['moderator', 'throttle:30,1,mod-seminars'])->name('moderation.seminars');
    Route::post('/moderation/seminars/{seminar}/remove', [SeminarModerationController::class, 'remove'])->whereNumber('seminar')->middleware(['moderator', 'throttle:20,1,mod-seminar-remove'])->name('moderation.seminars.remove');
    Route::post('/moderation/seminar-reports/{report}/dismiss', [SeminarModerationController::class, 'dismiss'])->whereNumber('report')->middleware(['moderator', 'throttle:30,1,mod-seminar-dismiss'])->name('moderation.seminars.dismiss');
    Route::get('/account/seminar-data', [SeminarsController::class, 'exportMyData'])->middleware('throttle:10,1,seminar-export')->name('seminars.export');
    Route::post('/seminars/{seminar}/removal-appeal', [SeminarsController::class, 'appealRemoval'])->whereNumber('seminar')->middleware('throttle:5,1,seminar-appeal')->name('seminars.appeal');
    Route::post('/moderation/seminar-appeals/{appeal}', [SeminarModerationController::class, 'decideAppeal'])->whereNumber('appeal')->middleware(['moderator', 'throttle:30,1,mod-seminar-appeal'])->name('moderation.seminars.appeal');
    Route::post('/moderation/seminars/{seminar}/bar/{person}', [SeminarModerationController::class, 'bar'])->whereNumber(['seminar', 'person'])->middleware(['moderator', 'throttle:30,1,mod-seminar-bar'])->name('moderation.seminars.bar');
    Route::post('/seminars/{seminar}/feedback', [SeminarsController::class, 'feedback'])->whereNumber('seminar')->middleware('throttle:20,1,seminars.feedback')->name('seminars.feedback');

    // In-app notifications about the signed-in person's own work (an answer to their question, an accepted answer, a verified solution, work added to the library).
    Route::get('/notifications', [NoticesController::class, 'index'])->middleware('throttle:60,1,notices')->name('notices');
    Route::get('/notifications/{id}/open', [NoticesController::class, 'open'])->whereNumber('id')->middleware('throttle:60,1,notices.open')->name('notices.open');
    Route::get('/notifications/arrivals', [NoticesController::class, 'arrivals'])->middleware('throttle:30,1,notices.arrivals')->name('notices.arrivals');
    Route::post('/notifications/archive-read', [NoticesController::class, 'archiveRead'])->middleware('throttle:20,1,notices.archive-read')->name('notices.archive-read');
    Route::post('/notifications/{id}/archive', [NoticesController::class, 'archive'])->whereNumber('id')->middleware('throttle:60,1,notices.archive')->name('notices.archive');
    Route::post('/notifications/{id}/restore', [NoticesController::class, 'restore'])->whereNumber('id')->middleware('throttle:60,1,notices.restore')->name('notices.restore');
    Route::post('/notifications/{id}/{answer}', [NoticesController::class, 'answerInvitation'])->whereNumber('id')->whereIn('answer', ['accept', 'decline'])->middleware('throttle:20,1,notices.answer')->name('notices.answer');
    // A person's own enquiries to InfoDot and the conversation on each (App\Http\Controllers\SupportEnquiriesController).
    Route::get('/support', [SupportEnquiriesController::class, 'index'])->middleware('throttle:60,1,support.mine')->name('support.index');
    Route::get('/support/{enquiry}', [SupportEnquiriesController::class, 'show'])->middleware('throttle:60,1,support.mine')->name('support.show');
    Route::post('/support/{enquiry}/reply', [SupportEnquiriesController::class, 'reply'])->middleware('throttle:10,1,support.reply')->name('support.reply');
    Route::get('/support/{enquiry}/files/{attachment}', [SupportEnquiriesController::class, 'attachment'])->whereNumber('attachment')->middleware('throttle:30,1,support.file')->name('support.attachment');
    Route::get('/notifications/settings', [NotificationPreferencesController::class, 'show'])->middleware('throttle:60,1,notices.settings')->name('notices.preferences');
    Route::post('/notifications/settings', [NotificationPreferencesController::class, 'update'])->middleware('throttle:20,1,notices.settings.update')->name('notices.preferences.update');
    Route::post('/notifications/read-all', [NoticesController::class, 'readAll'])->middleware('throttle:20,1,notices.read-all')->name('notices.read-all');
    Route::post('/notifications/preference', [NoticesController::class, 'preference'])->middleware('throttle:20,1,notices.preference')->name('notices.preference');

    // -------------------------------------------------------
    // Dot Points: balance, rewards, redemptions. Server-to-server with the points service; always the signed-in person's own.
    // -------------------------------------------------------
    Route::get('/points', [PointsController::class, 'index'])->middleware('throttle:60,1,points')->name('points');
    Route::post('/points/redeem', [PointsController::class, 'redeem'])->middleware(['not-demo', 'throttle:10,1,points.redeem'])->name('points.redeem');
    Route::post('/points/expiry-emails', [PointsController::class, 'updateExpiryEmails'])->middleware('throttle:20,1,points.expiry-emails')->name('points.expiry-emails');
    // Opt-in summary emails of what the signed-in person earned (off unless they choose weekly or monthly).
    Route::post('/points/digest-emails', [PointsController::class, 'updateDigestEmails'])->middleware('throttle:20,1,points.digest-emails')->name('points.digest-emails');
    // Opt in to let Dot.Memory remember the topics the signed-in person helps with (default off; turning it off erases).
    Route::post('/points/share-expertise', [ExpertiseSharingController::class, 'update'])->middleware('throttle:10,1,points.share-expertise')->name('points.share-expertise');
    Route::post('/points/share-expertise/erase', [ExpertiseSharingController::class, 'erase'])->middleware('throttle:10,1,points.share-expertise.erase')->name('points.share-expertise.erase');
    // Opt in to a list, for the signed-in person only, of open questions in the topics they have helped with.
    Route::post('/points/topic-suggestions', [TopicSuggestionsController::class, 'update'])->middleware('throttle:20,1,points.topic-suggestions')->name('points.topic-suggestions');

    // -------------------------------------------------------
    // Moderation: reports, appeals and the audit trail. Moderators only.
    // -------------------------------------------------------
    Route::get('/moderation', ModerationQueue::class)->middleware('moderator')->name('moderation');
    Route::get('/moderation/friction', [UxFrictionController::class, 'index'])->middleware(['moderator', 'throttle:30,1,moderation.friction'])->name('moderation.friction');
    Route::get('/moderation/topics', ModerationTopics::class)->middleware('moderator')->name('moderation.topics');
    // The Verified library desk: Dot.Brain's recommendations, the entries, and adding one by reference.
    Route::get('/moderation/library', ModerationLibrary::class)->middleware('moderator')->name('moderation.library');
    Route::post('/moderation/library', [LibraryEntryController::class, 'store'])->middleware(['moderator', 'throttle:30,1,moderation.library.add'])->name('moderation.library.add');

    // -------------------------------------------------------
    // R-76 P1: the gig board, the signed-in side. Every screen is a 404 until the `gigs` feature is open (the export and the moderators' queue
    // excepted: data rights and held money do not wait for the board).
    // -------------------------------------------------------
    Route::get('/gigs/mine', [GigsController::class, 'mine'])->name('gigs.mine');
    Route::get('/gigs/export', [GigsController::class, 'export'])->middleware('throttle:10,1,gigs.export')->name('gigs.export');
    Route::get('/gigs/start', [GigsController::class, 'earner'])->name('gigs.earner');
    Route::post('/gigs/start', [GigsController::class, 'becomeEarner'])->middleware('throttle:10,1,gigs.earner')->name('gigs.earner.store');
    Route::get('/gigs/payout', [GigsController::class, 'payout'])->name('gigs.payout');
    Route::post('/gigs/payout', [GigsController::class, 'savePayout'])->middleware('throttle:5,1,gigs.payout')->name('gigs.payout.store');
    Route::get('/business/{team:uuid}/gigs/new', [GigsController::class, 'create'])->name('gigs.create');
    Route::post('/business/{team:uuid}/gigs', [GigsController::class, 'store'])->middleware('throttle:20,1,gigs.store')->name('gigs.store');
    Route::post('/gigs/{gig}/apply', [GigsController::class, 'apply'])->whereUuid('gig')->middleware('throttle:20,1,gigs.apply')->name('gigs.apply');
    Route::post('/gigs/{gig}/withdraw', [GigsController::class, 'withdraw'])->whereUuid('gig')->middleware('throttle:20,1,gigs.act')->name('gigs.withdraw');
    Route::post('/gigs/{gig}/choose/{application}', [GigsController::class, 'choose'])->whereUuid('gig')->whereNumber('application')->middleware('throttle:10,1,gigs.pay')->name('gigs.choose');
    Route::post('/gigs/{gig}/pay', [GigsController::class, 'pay'])->whereUuid('gig')->middleware('throttle:10,1,gigs.pay')->name('gigs.pay');
    Route::post('/gigs/{gig}/cancel', [GigsController::class, 'cancel'])->whereUuid('gig')->middleware('throttle:20,1,gigs.act')->name('gigs.cancel');
    Route::post('/gigs/{gig}/step-away', [GigsController::class, 'stepAway'])->whereUuid('gig')->middleware('throttle:20,1,gigs.act')->name('gigs.step-away');
    Route::post('/gigs/{gig}/deliver', [GigsController::class, 'deliver'])->whereUuid('gig')->middleware('throttle:20,1,gigs.act')->name('gigs.deliver');
    Route::post('/gigs/{gig}/accept', [GigsController::class, 'accept'])->whereUuid('gig')->middleware('throttle:20,1,gigs.act')->name('gigs.accept');
    Route::post('/gigs/{gig}/changes', [GigsController::class, 'changes'])->whereUuid('gig')->middleware('throttle:20,1,gigs.act')->name('gigs.changes');
    Route::post('/gigs/{gig}/dispute', [GigsController::class, 'dispute'])->whereUuid('gig')->middleware('throttle:10,1,gigs.act')->name('gigs.dispute');
    Route::post('/gigs/{gig}/dispute/reply', [GigsController::class, 'disputeReply'])->whereUuid('gig')->middleware('throttle:10,1,gigs.act')->name('gigs.dispute.reply');
    Route::post('/gigs/{gig}/rate', [GigsController::class, 'rate'])->whereUuid('gig')->middleware('throttle:20,1,gigs.act')->name('gigs.rate');
    Route::post('/gigs/{gig}/report', [GigsController::class, 'report'])->whereUuid('gig')->middleware('throttle:10,1,gigs.report')->name('gigs.report');
    Route::post('/gigs/{gig}/block', [GigsController::class, 'block'])->whereUuid('gig')->middleware('throttle:10,1,gigs.act')->name('gigs.block');
    Route::get('/moderation/gigs', [GigModerationController::class, 'index'])->name('moderation.gigs');
    Route::post('/moderation/gigs/{gig}/decide', [GigModerationController::class, 'decide'])->whereUuid('gig')->middleware('throttle:20,1,moderation.gigs')->name('moderation.gigs.decide');
    Route::post('/moderation/gig-reports/{report}', [GigModerationController::class, 'resolve'])->whereNumber('report')->middleware('throttle:30,1,moderation.gigs')->name('moderation.gigs.resolve');

    // R-76 P2: saving idea-finder results, rating and improving packs, the Earn data export, and the pack review queue.
    Route::post('/earn/idea-finder/save', [EarnController::class, 'save'])->middleware('throttle:10,1,earn.save')->name('earn.save');
    Route::post('/earn/saved/{result}/delete', [EarnController::class, 'forget'])->whereNumber('result')->middleware('throttle:20,1,earn.save')->name('earn.forget');
    Route::get('/earn/export', [EarnController::class, 'export'])->middleware('throttle:10,1,earn.export')->name('earn.export');
    Route::post('/earn/packs/{pack:slug}/rate', [EarnController::class, 'rate'])->middleware('throttle:20,1,earn.rate')->name('earn.pack.rate');
    Route::post('/earn/packs/{pack:slug}/suggest', [EarnController::class, 'suggest'])->middleware('throttle:10,1,earn.suggest')->name('earn.pack.suggest');
    // R-76 P4: joining as a partner, naming a business's partner, the partner's payout account and payouts.
    Route::post('/earn/partners', [PartnerController::class, 'join'])->middleware('throttle:10,1,earn.partners.join')->name('earn.partners.join');
    Route::post('/earn/partners/payout-account', [PartnerController::class, 'savePayout'])->middleware('throttle:5,1,earn.partners.payout')->name('earn.partners.payout-account');
    Route::post('/earn/partners/payout', [PartnerController::class, 'payout'])->middleware('throttle:5,1,earn.partners.payout')->name('earn.partners.payout');
    Route::post('/business/{team:uuid}/partner', [PartnerController::class, 'claim'])->middleware('throttle:10,1,earn.partners.claim')->name('earn.partners.claim');
    // R-76 P5: starting a business like a published model, a business sharing its own, the review queue, and the challenge.
    Route::post('/earn/models/{model}/copy', [CopyAndChallengeController::class, 'copy'])->whereNumber('model')->middleware('throttle:10,1,earn.models.copy')->name('earn.model.copy');
    Route::get('/business/{team:uuid}/model', [CopyAndChallengeController::class, 'share'])->name('earn.share');
    Route::post('/business/{team:uuid}/model', [CopyAndChallengeController::class, 'submit'])->middleware('throttle:10,1,earn.share')->name('earn.share.submit');
    Route::post('/business/{team:uuid}/model/withdraw', [CopyAndChallengeController::class, 'withdrawModel'])->middleware('throttle:10,1,earn.share')->name('earn.share.withdraw');
    Route::get('/moderation/models', [CopyAndChallengeController::class, 'reviewQueue'])->name('earn.models.review');
    Route::post('/moderation/models/{model}/publish', [CopyAndChallengeController::class, 'publish'])->whereNumber('model')->middleware('throttle:30,1,earn.review')->name('earn.models.publish');
    Route::post('/earn/challenge', [CopyAndChallengeController::class, 'start'])->middleware('throttle:10,1,earn.challenge.start')->name('earn.challenge.start');
    Route::post('/earn/challenge/tick', [CopyAndChallengeController::class, 'tick'])->middleware('throttle:60,1,earn.challenge.tick')->name('earn.challenge.tick');
    Route::post('/earn/challenge/leave', [CopyAndChallengeController::class, 'leave'])->middleware('throttle:10,1,earn.challenge.start')->name('earn.challenge.leave');
    // R-76 P3: starter kits.
    Route::get('/earn/packs/{pack:slug}/kit', [StarterKitController::class, 'show'])->name('earn.kit');
    Route::post('/earn/packs/{pack:slug}/kit', [StarterKitController::class, 'store'])->middleware('throttle:5,1,earn.kit')->name('earn.kit.store');
    Route::post('/earn/packs/{pack:slug}/kit/tick', [StarterKitController::class, 'tick'])->middleware('throttle:30,1,earn.kit')->name('earn.kit.tick');
    Route::get('/moderation/packs', [PackReviewController::class, 'index'])->name('earn.review');
    Route::get('/moderation/packs/{pack:slug}', [PackReviewController::class, 'edit'])->name('earn.review.edit');
    Route::post('/moderation/packs/{pack:slug}', [PackReviewController::class, 'update'])->middleware('throttle:30,1,earn.review')->name('earn.review.update');
    Route::post('/moderation/packs/{pack:slug}/publish', [PackReviewController::class, 'publish'])->middleware('throttle:30,1,earn.review')->name('earn.review.publish');
    Route::post('/moderation/packs/{pack:slug}/withdraw', [PackReviewController::class, 'withdraw'])->middleware('throttle:30,1,earn.review')->name('earn.review.withdraw');
    // Knowledge to execution, Phase 2: the process template review queue.
    Route::get('/moderation/process-templates', [TemplateReviewController::class, 'index'])->name('process-templates.review');
    Route::get('/moderation/process-templates/{template}', [TemplateReviewController::class, 'edit'])->name('process-templates.review.edit');
    Route::post('/moderation/process-templates/publish-all', [TemplateReviewController::class, 'publishAll'])->middleware('throttle:30,1,earn.review')->name('process-templates.review.publish-all');
    Route::post('/moderation/process-templates/{template}', [TemplateReviewController::class, 'update'])->middleware('throttle:30,1,earn.review')->name('process-templates.review.update');
    Route::post('/moderation/process-templates/{template}/publish', [TemplateReviewController::class, 'publish'])->middleware('throttle:30,1,earn.review')->name('process-templates.review.publish');
    Route::post('/moderation/process-templates/{template}/withdraw', [TemplateReviewController::class, 'withdraw'])->middleware('throttle:30,1,earn.review')->name('process-templates.review.withdraw');
    Route::post('/moderation/pack-suggestions/{suggestion}', [PackReviewController::class, 'suggestion'])->whereNumber('suggestion')->middleware('throttle:30,1,earn.review')->name('earn.review.suggestion');
});

// -------------------------------------------------------
// Outside Pages
// -------------------------------------------------------
Route::get('/home', 'App\Http\Controllers\HomeController@index')->name('dashboard');
Route::post('/home/getting-started/dismiss', 'App\Http\Controllers\HomeController@dismissGettingStarted')->middleware('throttle:20,1,getting-started')->name('getting-started.dismiss');
Route::get('/about', 'App\Http\Controllers\PagesController@about')->name('about');
// The contact page and the support desk behind it: the form saves first and emails second (App\Http\Controllers\ContactController).
Route::get('/contact', [ContactController::class, 'show'])->middleware('throttle:60,1,contact.show')->name('contact');
Route::post('/contact-send', [ContactController::class, 'store'])->middleware('throttle:8,10,send-contact')->name('send-contact');
Route::get('/contact/thanks/{reference}', [ContactController::class, 'thanks'])->middleware(['signed', 'throttle:30,1,contact.thanks'])->name('contact.thanks');
// Help that does not need an account, and the state of each platform.
Route::get('/help', [HelpController::class, 'index'])->middleware('throttle:60,1,help')->name('help');
Route::get('/help/{article}', [HelpController::class, 'show'])->middleware('throttle:60,1,help')->name('help.article');
Route::get('/status', PlatformStatusController::class)->middleware('throttle:60,1,status')->name('status');
Route::get('/faqs', 'App\Http\Controllers\PagesController@faqs')->name('faqs');
Route::get('/complains', 'App\Http\Controllers\PagesController@complains')->name('complains');
Route::get('/features', 'App\Http\Controllers\PagesController@features')->name('features');
Route::get('/business-tools', 'App\Http\Controllers\PagesController@businessTools')->name('business-tools');
// Nicer, canonical URLs for the legal pages. Jetstream's termsAndPrivacyPolicy feature also
// auto-registers /terms-of-service and /privacy-policy under route names terms.show/policy.show
// (see vendor/laravel/jetstream/routes/livewire.php) — registering those same names again here
// on a different URI would silently evict one of the two from Laravel's route name lookup table
// (RouteCollection keys allRoutes by method+URI, so same-name-different-URI routes fight over the
// name; see Illuminate\Routing\RouteCollection::refreshNameLookups()). Keeping distinct names
// avoids the collision; both URIs render the same resources/markdown/*.md source either way.
Route::get('/terms', 'App\Http\Controllers\PagesController@terms')->name('terms');
Route::get('/policy', 'App\Http\Controllers\PagesController@policy')->name('policy');
Route::get('/cookies', 'App\Http\Controllers\PagesController@cookies')->name('cookies');
// R-71: the cookie banner's answer (Accept or Decline), also used to change it on the Cookie Policy page.
Route::post('/cookie-consent', CookieConsentController::class)->middleware('throttle:20,1,cookie.consent')->name('cookie-consent');
Route::get('/security', 'App\Http\Controllers\PagesController@security')->name('security');
Route::get('/solution-results', 'App\Http\Controllers\PagesController@solution_search_results')->middleware('throttle:30,1,solution-results')->name('solution_search_results');
// Reading a question or a solution needs an account; finding one does not. A signed-out visitor (or a search engine) who follows a link to
// something shared with everyone gets a preview and the way in; anything else still sends them to sign in (App\Support\KnowledgePreview).
Route::get('/solution/view/{id}', 'App\Http\Controllers\Solutions\SolutionsController@view_solution')->whereNumber('id')->middleware('throttle:120,1,solutions.view')->name('solutions.view');
Route::get('/question/view/{qid}', 'App\Http\Controllers\Questions\QuestionsController@view')->whereNumber('qid')->middleware('throttle:120,1,questions.view')->name('questions.view');

// ===============================================================

// Liveness probe used by the deploy's smoke check and by monitoring. GET only, so
// a POST answers a small 405 instead of reaching a controller. One `select 1`: with the database down this is a
// 500 (the exception text is not shown with APP_DEBUG=false), not a green "OK". Limited per address like /ready,
// because it runs a query for anyone who asks.
Route::get('/up', function () {
    DB::select('select 1');

    return response('OK', 200, ['Content-Type' => 'text/plain']);
})->middleware('throttle:60,1,up')->name('up');

// A short link to a seminar that always opens (it goes to the seminar page, signing in first when needed).
Route::get('/j/{code}', [SeminarsController::class, 'short'])->where('code', '[A-Za-z0-9]{6,12}')->middleware('throttle:60,1,seminar-short')->name('seminars.short');
