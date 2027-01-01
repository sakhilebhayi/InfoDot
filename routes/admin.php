<?php

use App\Http\Controllers\Admin\DigestController;
use App\Http\Controllers\Admin\GrowthCentreController;
use App\Http\Controllers\Admin\HomepageController;
use App\Http\Controllers\Admin\ManageController;
use App\Http\Controllers\Admin\Platforms\BrandingController;
use App\Http\Controllers\Admin\Platforms\BundlesController;
use App\Http\Controllers\Admin\Platforms\CatalogueController;
use App\Http\Controllers\Admin\Platforms\CommercialController;
use App\Http\Controllers\Admin\Platforms\CompaniesController;
use App\Http\Controllers\Admin\Platforms\ConnectionsController;
use App\Http\Controllers\Admin\Platforms\InfrastructureController;
use App\Http\Controllers\Admin\Platforms\RecordsController;
use App\Http\Controllers\Admin\SupportDeskController;
use Illuminate\Support\Facades\Route;

/*
| The platform admin centre (R-50 section 9). Every route here is behind sign-in, a verified email address and the
| `administer-platforms` gate (the `platform.admin` middleware): a moderator, a company owner and a member all get 403.
| There is deliberately no route that grants or revokes the platform administrator role: that is done only from the
| command line on the host (`platform-admin:grant`).
*/

Route::middleware(['web', 'auth:sanctum', 'verified', 'platform.admin'])->prefix('/admin/platforms')->name('admin.platforms')->group(function () {
    Route::controller(CatalogueController::class)->group(function () {
        Route::get('/', 'index')->middleware('throttle:60,1,admin.platforms');
        Route::get('/catalogue/{entry:key}', 'show')->middleware('throttle:60,1,admin.platforms.view')->name('.platform');
        Route::post('/catalogue/{entry:key}', 'update')->middleware('throttle:30,1,admin.platforms.act')->name('.platform.update');
        Route::post('/catalogue/{entry:key}/features', 'registerFeature')->middleware('throttle:30,1,admin.platforms.act')->name('.features.store');
        Route::post('/catalogue/{entry:key}/features/{feature}', 'updateFeature')->whereNumber('feature')->middleware('throttle:30,1,admin.platforms.act')->name('.feature.update');
        Route::post('/catalogue/{entry:key}/plans', 'storePlan')->middleware('throttle:30,1,admin.platforms.act')->name('.plans.store');
        Route::get('/plans/{plan}', 'plan')->whereNumber('plan')->middleware('throttle:60,1,admin.platforms.view')->name('.plan');
        Route::post('/plans/{plan}', 'updatePlan')->whereNumber('plan')->middleware('throttle:30,1,admin.platforms.act')->name('.plan.update');
        Route::post('/plans/{plan}/{decision}', 'decidePlan')->whereNumber('plan')->whereIn('decision', ['approve', 'withdraw'])->middleware('throttle:30,1,admin.platforms.act')->name('.plan.decide');
    });

    Route::controller(BundlesController::class)->group(function () {
        Route::get('/bundles', 'index')->middleware('throttle:60,1,admin.platforms.view')->name('.bundles');
        Route::post('/bundles', 'store')->middleware('throttle:30,1,admin.platforms.act')->name('.bundles.store');
        Route::get('/bundles/{bundle}', 'show')->whereNumber('bundle')->middleware('throttle:60,1,admin.platforms.view')->name('.bundle');
        Route::post('/bundles/{bundle}', 'update')->whereNumber('bundle')->middleware('throttle:30,1,admin.platforms.act')->name('.bundle.update');
        Route::post('/bundles/{bundle}/{decision}', 'decide')->whereNumber('bundle')->whereIn('decision', ['approve', 'withdraw'])->middleware('throttle:30,1,admin.platforms.act')->name('.bundle.decide');
    });

    Route::controller(CompaniesController::class)->group(function () {
        Route::get('/companies', 'index')->middleware('throttle:60,1,admin.platforms.view')->name('.companies');
        Route::get('/companies/{team:uuid}', 'show')->whereUuid('team')->middleware('throttle:60,1,admin.platforms.view')->name('.company');
        Route::post('/companies/{team:uuid}/{action}', 'act')->whereUuid('team')->whereIn('action', ['grant', 'trial', 'suspend', 'restore', 'cancel', 'access'])->middleware('throttle:30,1,admin.platforms.act')->name('.company.act');
    });

    // R-54: how each platform looks on the central sign-in and registration pages.
    Route::controller(BrandingController::class)->group(function () {
        Route::get('/branding', 'index')->middleware('throttle:60,1,admin.platforms.view')->name('.branding');
        Route::get('/branding/{platform:slug}', 'edit')->middleware('throttle:60,1,admin.platforms.view')->name('.branding.edit');
        Route::post('/branding/{platform:slug}/preview', 'preview')->middleware('throttle:60,1,admin.platforms.view')->name('.branding.preview');
        Route::post('/branding/{platform:slug}', 'publish')->middleware('throttle:30,1,admin.platforms.act')->name('.branding.publish');
    });

    // What InfoDot has on record about each platform: read only, and never shown to a business.
    Route::get('/infrastructure', InfrastructureController::class)->middleware('throttle:60,1,admin.platforms.view')->name('.infrastructure');

    // R-81 Dot Connect: which platform may call which, the passes issued and refused, and the people and company changes waiting to be told.
    Route::controller(ConnectionsController::class)->group(function () {
        Route::get('/connections', 'index')->middleware('throttle:60,1,admin.platforms.view')->name('.connections');
        Route::post('/connections/events/{row}/retry', 'retry')->whereNumber('row')->middleware('throttle:30,1,admin.platforms.act')->name('.connections.retry');
    });

    // Commercial readiness C2: whether InfoDot takes money. Changing it needs the mode's name typed and a reason.
    Route::controller(CommercialController::class)->group(function () {
        Route::get('/commercial', 'show')->middleware('throttle:60,1,admin.platforms.view')->name('.commercial');
        Route::post('/commercial', 'update')->middleware('throttle:10,1,admin.commercial.act')->name('.commercial.update');
        Route::post('/commercial/settings', 'updateSettings')->middleware('throttle:10,1,admin.commercial.act')->name('.commercial.settings');
        Route::post('/commercial/test-recipients', 'updateTestRecipients')->middleware('throttle:10,1,admin.commercial.act')->name('.commercial.recipients');
    });

    Route::controller(RecordsController::class)->group(function () {
        Route::get('/outbox', 'outbox')->middleware('throttle:60,1,admin.platforms.view')->name('.outbox');
        Route::post('/outbox/{row}/retry', 'retry')->whereNumber('row')->middleware('throttle:30,1,admin.platforms.act')->name('.outbox.retry');
        Route::get('/payments', 'payments')->middleware('throttle:60,1,admin.platforms.view')->name('.payments');
        Route::get('/audit', 'audit')->middleware('throttle:60,1,admin.platforms.view')->name('.audit');
    });
});

// Owner, 2026-12-26: which homepage visitors see. The official InfoDot account only; the controller checks it on every request.
Route::middleware(['web', 'auth:sanctum', 'verified'])->prefix('/admin/homepage')->group(function () {
    Route::get('/', [HomepageController::class, 'show'])->middleware('throttle:60,1,admin.homepage')->name('admin.homepage');
    Route::post('/', [HomepageController::class, 'update'])->middleware('throttle:30,1,admin.homepage.act')->name('admin.homepage.update');
    Route::get('/{version}', [HomepageController::class, 'preview'])->where('version', '[a-z]+')->middleware('throttle:60,1,admin.homepage')->name('admin.homepage.preview');
});

// The page for managing InfoDot itself (owner brief, 2027-01-01): the official account alone, checked again in the controller.
Route::middleware(['web', 'auth:sanctum', 'verified', 'platform.admin'])->prefix('/admin/manage')->controller(ManageController::class)->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1,admin.manage')->name('admin.manage');
    Route::post('/people/{user}', 'decide')->whereNumber('user')->middleware('throttle:60,1,admin.manage.act')->name('admin.manage.decide');
});

// R-59 Phase 1D: the Growth Centre (platform administrators only).
Route::middleware(['web', 'auth:sanctum', 'verified', 'platform.admin'])->prefix('/admin/growth')->group(function () {
    Route::get('/{tab?}', [GrowthCentreController::class, 'show'])->where('tab', 'overview|funnel|channels|geography|platforms|referrals|emails|targets|pilot|digest')->middleware('throttle:60,1,admin.growth')->name('admin.growth');
    Route::post('/emails', [GrowthCentreController::class, 'updateEmails'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.emails');
    Route::post('/targets', [GrowthCentreController::class, 'updateTargets'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.targets');
    // Market brief (owner 2026-12-15): the businesses in the first pilot.
    Route::post('/pilot', [GrowthCentreController::class, 'addPilot'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.pilot');
    Route::post('/pilot/{pilot}/remove', [GrowthCentreController::class, 'removePilot'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.pilot.remove');
    // The Business Growth Digest editor (owner brief 2026-12-15). Any platform administrator may approve (owner, 2026-12-15).
    Route::post('/digest', [DigestController::class, 'store'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.digest.store');
    Route::get('/digest/{edition}/edit', [DigestController::class, 'edit'])->middleware('throttle:60,1,admin.growth')->name('admin.growth.digest.edit');
    Route::get('/digest/{edition}/preview', [DigestController::class, 'preview'])->middleware('throttle:60,1,admin.growth')->name('admin.growth.digest.preview');
    Route::post('/digest/{edition}', [DigestController::class, 'update'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.digest.update');
    Route::post('/digest/{edition}/approve', [DigestController::class, 'approve'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.digest.approve');
    Route::post('/digest/{edition}/withdraw', [DigestController::class, 'withdraw'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.digest.withdraw');
    Route::post('/digest/{edition}/delete', [DigestController::class, 'destroy'])->middleware('throttle:30,1,admin.growth.act')->name('admin.growth.digest.delete');
    Route::post('/digest/{edition}/test', [DigestController::class, 'test'])->middleware('throttle:6,1,admin.growth.digest.test')->name('admin.growth.digest.test');
});
Route::post('/admin/growth/tiers', [GrowthCentreController::class, 'updateTiers'])->middleware(['web', 'auth:sanctum', 'verified', 'platform.admin', 'throttle:30,1,admin.growth.act'])->name('admin.growth.tiers');

// The support desk: enquiries from the contact page. Same gate as the rest of the admin centre.
Route::middleware(['web', 'auth:sanctum', 'verified', 'platform.admin'])->prefix('/admin/support')->name('admin.support')->controller(SupportDeskController::class)->group(function () {
    Route::get('/', 'index')->middleware('throttle:60,1,admin.support.view');
    Route::get('/{enquiry}', 'show')->middleware('throttle:60,1,admin.support.view')->name('.show');
    Route::post('/{enquiry}/reply', 'reply')->middleware('throttle:30,1,admin.support.act')->name('.reply');
    Route::post('/{enquiry}/note', 'note')->middleware('throttle:30,1,admin.support.act')->name('.note');
    Route::post('/{enquiry}/status', 'status')->middleware('throttle:30,1,admin.support.act')->name('.status');
    Route::post('/{enquiry}/assign', 'assign')->middleware('throttle:30,1,admin.support.act')->name('.assign');
    Route::post('/{enquiry}/resend', 'resend')->middleware('throttle:10,1,admin.support.act')->name('.resend');
    Route::get('/{enquiry}/files/{attachment}', 'attachment')->whereNumber('attachment')->middleware('throttle:30,1,admin.support.view')->name('.attachment');
});
