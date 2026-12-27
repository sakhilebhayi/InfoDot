<?php

use App\Http\Controllers\Analytics\AnalyticsController;
use App\Http\Controllers\ConnectedPlatformsController;
use App\Http\Controllers\DidItWorkController;
use App\Http\Controllers\Guide\GuideController;
use App\Http\Controllers\Onboarding\BusinessController;
use App\Http\Controllers\Onboarding\DiscoveryController;
use App\Http\Controllers\Onboarding\GrowthController;
use App\Http\Controllers\Onboarding\JoinController;
use App\Http\Controllers\Onboarding\JourneyStepController;
use App\Http\Controllers\Onboarding\KnowledgeController;
use App\Http\Controllers\Onboarding\RecommendationsController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\PlatformAccessController;
use App\Http\Controllers\PlatformCatalogueController;
use App\Http\Controllers\PlatformLaunchController;
use App\Http\Controllers\PlatformPlansController;
use App\Http\Controllers\ReferralsController;
use App\Http\Controllers\ResourceOpenController;
use App\Http\Controllers\TeamBillingController;
use App\Http\Controllers\TeamLicencesController;
use App\Livewire\EcosystemWidget;
use Illuminate\Support\Facades\Route;

/*
 * The dashboard, the platform switcher and the platform catalogue, licences, and the people in the company.
 * Loaded from routes/web.php, inside the signed-in group. Order matters: keep routes where they are.
 */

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

// Guided onboarding G2: joining in five short screens, behind the joining switch.
Route::prefix('/onboarding/join')->name('joining.')->group(function () {
    Route::get('/', [JoinController::class, 'situation'])->middleware('throttle:60,1,join')->name('situation');
    Route::post('/', [JoinController::class, 'saveSituation'])->middleware('throttle:30,1,join.write')->name('situation.save');
    Route::get('/kind', [JoinController::class, 'kind'])->middleware('throttle:60,1,join')->name('kind');
    Route::post('/kind', [JoinController::class, 'saveKind'])->middleware('throttle:30,1,join.write')->name('kind.save');
    Route::get('/name', [JoinController::class, 'name'])->middleware('throttle:60,1,join')->name('name');
    Route::post('/name', [JoinController::class, 'saveName'])->middleware('throttle:10,1,onboarding.business')->name('name.save');
    Route::get('/{team:uuid}/now', [JoinController::class, 'now'])->middleware('throttle:60,1,join')->name('now');
    Route::post('/{team:uuid}/now', [JoinController::class, 'saveNow'])->middleware('throttle:30,1,join.write')->name('now.save');
    Route::get('/{team:uuid}/first', [JoinController::class, 'first'])->middleware('throttle:60,1,join')->name('first');
});

// R-59 Phase 1B: the platforms that fit what the business told us, each with the reason it was chosen.
Route::post('/journey/steps/{stage}/skip', [JourneyStepController::class, 'skip'])->middleware('throttle:30,1,journey.skip')->name('journey.skip');
Route::post('/journey/steps/{stage}/restore', [JourneyStepController::class, 'restore'])->middleware('throttle:30,1,journey.skip')->name('journey.restore');
Route::get('/journey/growth', [GrowthController::class, 'dashboard'])->middleware('throttle:60,1,journey.growth')->name('journey.growth');
Route::get('/journey/customers', [GrowthController::class, 'customers'])->middleware('throttle:60,1,journey.customers')->name('journey.customers');
Route::get('/journey/knowledge', [KnowledgeController::class, 'index'])->name('journey.knowledge');
Route::post('/solution/{id}/save', [KnowledgeController::class, 'toggle'])->whereNumber('id')->middleware('throttle:60,1,solutions.save')->name('solutions.save');
Route::post('/solution/{id}/did-it-work', [DidItWorkController::class, 'solution'])->whereNumber('id')->middleware('throttle:30,1,solutions.worked')->name('solutions.worked');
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

// Business Guide G2: the guide's answers, behind the business_guide switch. Nothing is stored; a POST, so questions stay out of access logs.
Route::post('/guide/suggestions', [GuideController::class, 'suggestions'])->middleware('throttle:30,1,guide-suggestions')->name('guide.suggestions');
Route::post('/guide/answer', [GuideController::class, 'answer'])->middleware('throttle:30,1,guide-answer')->name('guide.answer');
