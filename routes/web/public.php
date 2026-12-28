<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BookingPublicController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\BrandingImageController;
use App\Http\Controllers\BusinessDirectoryController;
use App\Http\Controllers\BusinessFeatureController;
use App\Http\Controllers\BusinessInsightsController;
use App\Http\Controllers\BusinessProfileController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\DigestArchiveController;
use App\Http\Controllers\DigestConsentController;
use App\Http\Controllers\Earn\CopyAndChallengeController;
use App\Http\Controllers\Earn\EarnController;
use App\Http\Controllers\Earn\PartnerController;
use App\Http\Controllers\FindCustomersController;
use App\Http\Controllers\Gigs\GigsController;
use App\Http\Controllers\HomepageEventController;
use App\Http\Controllers\JoinLinkController;
use App\Http\Controllers\NotificationPreferencesController;
use App\Http\Controllers\ProcessLibraryController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SkillsController;
use App\Http\Controllers\WebManifestController;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EndSuspendedSession;
use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Sso\PlatformContext;
use App\Support\HomepageVersions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Jetstream\Http\Middleware\AuthenticateSession;

/*
 * Pages and endpoints anyone may reach without signing in.
 * Loaded from routes/web.php. Order matters: keep routes where they are.
 */

Route::post('/csp-report', CspReportController::class)->middleware('throttle:60,1,csp-report')->name('csp.report');
Route::get('/ready', ReadinessController::class)->middleware('throttle:60,1,ready')->name('ready');
// Owner, 2026-12-26: the official account chooses which homepage visitors see (App\Support\HomepageVersions, /admin/homepage).
Route::get('/', function (Request $request) {
    $version = HomepageVersions::current();
    HomepageVersions::shown($request, $version);

    return view(HomepageVersions::view($version));
})->name('welcome');

// R-80: the homepage reports what it is doing as counts (button presses, how far the story is read). Nothing about the visitor is kept.
Route::post('/home/track/{event}', HomepageEventController::class)->whereIn('event', HomepageEventController::events())->middleware('throttle:60,1,home.track')->name('home.track');

// The public pages a crawler may index (R-17 §13). Everything else is behind sign-in.
// The business directory and business pages (R-33): open to visitors for businesses that chose
// "anyone"; each page decides who may see it from the business's own setting.
// The public list of process templates, titles only (owner, 2026-12-11).
Route::get('/business-processes', ProcessLibraryController::class)->middleware('throttle:120,1,process-library')->name('process-library');
Route::get('/business-processes/{template}', [ProcessLibraryController::class, 'show'])->middleware('throttle:120,1,process-library')->name('process-library.show');

// "What do you know how to do?" (owner brief 2026-12-26, skills to business): from a skill to the businesses it can become.
Route::get('/skills', SkillsController::class)->middleware('throttle:60,1,skills')->name('skills');

// "Find your customers" (owner brief 2026-12-27, customer acquisition C1): the ways of finding customers, behind the find_customers switch.
Route::get('/find-your-customers', FindCustomersController::class)->middleware('throttle:60,1,find-customers')->name('find-customers');

// The Business Growth Digest (owner brief 2026-12-15): published editions and their Atom feeds.
Route::get('/digest/unsubscribe/{user}', [DigestConsentController::class, 'unsubscribe'])->whereNumber('user')->middleware(['signed', 'throttle:30,1,digest.unsubscribe'])->name('digest.unsubscribe');
Route::post('/digest/unsubscribe/{user}', [DigestConsentController::class, 'confirm'])->whereNumber('user')->middleware(['signed', 'throttle:120,1,digest.unsubscribe.confirm']);
Route::get('/digest', [DigestArchiveController::class, 'index'])->middleware('throttle:120,1,digest')->name('digest.index');
Route::get('/digest/feed', [DigestArchiveController::class, 'feed'])->middleware('throttle:120,1,digest')->name('digest.feed');
Route::get('/digest/feed/{theme}', [DigestArchiveController::class, 'feed'])->where('theme', '[a-z_]+')->middleware('throttle:120,1,digest')->name('digest.feed.theme');
Route::get('/digest/{edition}', [DigestArchiveController::class, 'show'])->middleware('throttle:120,1,digest')->name('digest.show');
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
