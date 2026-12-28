<?php

use App\Http\Controllers\AccountsDeskController;
use App\Http\Controllers\AppointmentRequestController;
use App\Http\Controllers\BookingClosuresController;
use App\Http\Controllers\BookingHoursController;
use App\Http\Controllers\BookingProvidersController;
use App\Http\Controllers\BookingPublicController;
use App\Http\Controllers\BookingReportsController;
use App\Http\Controllers\BookingSettingsController;
use App\Http\Controllers\BookingTypesController;
use App\Http\Controllers\BusinessAppointmentsController;
use App\Http\Controllers\BusinessAskController;
use App\Http\Controllers\BusinessCollectionController;
use App\Http\Controllers\BusinessFeatureController;
use App\Http\Controllers\BusinessGoalController;
use App\Http\Controllers\BusinessInboxController;
use App\Http\Controllers\BusinessInsightsController;
use App\Http\Controllers\BusinessKindController;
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
use App\Http\Controllers\CustomerResultsController;
use App\Http\Controllers\CustomerTryController;
use App\Http\Controllers\DecisionsController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DidItWorkController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\FindCustomersController;
use App\Http\Controllers\HomeStageController;
use App\Http\Controllers\IdentityDeskController;
use App\Http\Controllers\JourneyDeskController;
use App\Http\Controllers\JourneyProgressController;
use App\Http\Controllers\JourneySetupController;
use App\Http\Controllers\MyBookingsController;
use App\Http\Controllers\ProcessInsightsController;
use App\Http\Controllers\ProcessRunController;
use App\Http\Controllers\ProcessTemplateController;
use App\Http\Controllers\SalesPipelineController;
use App\Http\Controllers\StepHelpController;
use App\Http\Controllers\UsualWeekController;
use App\Http\Controllers\VerificationDeskController;
use App\Http\Controllers\WeekController;
use App\Http\Controllers\WorkChoiceController;
use Illuminate\Support\Facades\Route;

/*
 * A company's own pages, booking set-up, profile, workspace, journey, processes, inbox and verification.
 * Loaded from routes/web.php, inside the signed-in group. Order matters: keep routes where they are.
 */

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

// Business navigation N4: decisions about a line of the one list of work, behind its own switch.
Route::post('/business/{team:uuid}/work', [WorkChoiceController::class, 'store'])->middleware('throttle:60,1,business.work')->name('business.work.choose');
Route::post('/business/{team:uuid}/work/{choice}/back', [WorkChoiceController::class, 'bringBack'])->whereNumber('choice')->middleware('throttle:60,1,business.work')->name('business.work.back');
// Guided onboarding G4: the week's review, behind the week switch.
Route::post('/business/{team:uuid}/week/close', [WeekController::class, 'closeReview'])->middleware('throttle:30,1,business.week')->name('business.week.close');

// Guided onboarding G7: the lists that usually come round in this kind of business, behind their own switch.
Route::prefix('/business/{team:uuid}/usual-week')->name('business.usual')->controller(UsualWeekController::class)->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1,business.usual');
    Route::post('/', 'take')->middleware('throttle:30,1,business.usual.write')->name('.take');
    Route::post('/works', 'works')->middleware('throttle:30,1,business.usual.write')->name('.works');
    Route::post('/runs/{run}', 'tick')->middleware('throttle:60,1,business.usual.tick')->name('.tick');
});

// Guided onboarding G6: the homepage by stage, behind its own switch.
Route::prefix('/business/{team:uuid}/home')->name('business.home')->controller(HomeStageController::class)->middleware('throttle:30,1,business.home')->group(function () {
    Route::post('/view', 'view')->name('.view');
    Route::post('/told', 'told')->name('.told');
    Route::post('/works', 'works')->name('.works');
});

// Business journey, Phase C1: the setup check, behind the journey desk switch.
Route::prefix('/business/{team:uuid}/journey')->name('business.journey')->group(function () {
    Route::get('/setup', [JourneySetupController::class, 'show'])->name('.setup');
    // Business workspace, W2: where the business stands.
    Route::get('/progress', [JourneyProgressController::class, 'show'])->middleware('throttle:60,1,business.journey.progress')->name('.progress');
    // Guided onboarding G1: the kind of business, and what it must do from earlier levels, behind the journey fit switch.
    Route::get('/kind', [BusinessKindController::class, 'show'])->middleware('throttle:60,1,business.journey.kind')->name('.kind');
    Route::post('/kind', [BusinessKindController::class, 'store'])->middleware('throttle:30,1,business.journey.write')->name('.kind.store');
    Route::delete('/kind/{kind}', [BusinessKindController::class, 'destroy'])->middleware('throttle:30,1,business.journey.write')->name('.kind.destroy');
    Route::post('/setup/earlier', [JourneySetupController::class, 'earlier'])->middleware('throttle:30,1,business.journey.write')->name('.setup.earlier');
    Route::post('/setup/employs', [JourneySetupController::class, 'employs'])->middleware('throttle:30,1,business.journey.write')->name('.setup.employs');
    Route::post('/setup/level', [JourneySetupController::class, 'chooseLevel'])->middleware('throttle:30,1,business.journey.write')->name('.setup.level');
    Route::post('/templates/{template}/start', [JourneyDeskController::class, 'start'])->middleware('throttle:10,1,business.processes.write')->name('.start');
    Route::post('/setup/levels/{level}', [JourneySetupController::class, 'answer'])->whereNumber('level')->middleware('throttle:30,1,business.journey.write')->name('.setup.answer');
});

// Customer acquisition C2: a way of finding customers the business does not want suggested, behind the find_customers switch.
Route::prefix('/business/{team:uuid}/customer-methods/{slug}')->name('business.customer-methods')->controller(FindCustomersController::class)->middleware('throttle:30,1,business.customer-methods')->group(function () {
    Route::post('/set-aside', 'setAside')->name('.set-aside');
    Route::post('/bring-back', 'bringBack')->name('.bring-back');
});

// Customer acquisition C7: what each way of finding customers brought in, behind the customer_results switch.
Route::get('/business/{team:uuid}/customer-results', CustomerResultsController::class)->middleware('throttle:60,1,business.customer-results')->name('business.customer-results');

// Business Operating System R5: what waits for this person's decision, behind the decisions switch.
Route::get('/business/{team:uuid}/decisions', [DecisionsController::class, 'show'])->middleware('throttle:60,1,business.decisions')->name('business.decisions');

// Business Operating System R1 and R2: the business's departments, behind the departments switch. Everyone in the business reads the list and
// each department's page (a private one only its own people); the owner and administrators set them up.
Route::prefix('/business/{team:uuid}/departments')->name('business.departments')->controller(DepartmentController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/place', 'place')->middleware('throttle:30,1,business.departments.write')->name('.place');
    Route::post('/start', 'start')->middleware('throttle:30,1,business.departments.write')->name('.start');
    Route::get('/{key}', 'show')->name('.show');
    Route::get('/{key}/settings', 'settings')->name('.settings');
    Route::post('/{key}', 'update')->middleware('throttle:60,1,business.departments.write')->name('.update');
    Route::post('/{key}/on', 'enable')->middleware('throttle:60,1,business.departments.write')->name('.enable');
    Route::post('/{key}/off', 'disable')->middleware('throttle:60,1,business.departments.write')->name('.disable');
    Route::post('/{key}/people', 'person')->middleware('throttle:60,1,business.departments.write')->name('.person');
    Route::delete('/{key}/people/{person}', 'removePerson')->whereNumber('person')->middleware('throttle:60,1,business.departments.write')->name('.person.remove');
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

// Guided onboarding G8: help with one step, opened from the platform that holds its work. The step's id is all the platform knows.
Route::get('/steps/{step:uuid}/help', StepHelpController::class)->whereUuid('step')->middleware('throttle:60,1,steps.help')->name('business.step-help');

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
    Route::post('/runs/{run}/did-it-work', [DidItWorkController::class, 'run'])->middleware('throttle:30,1,business.processes.run')->name('.run.worked');
    // Customer acquisition C3: the plan for a way of finding customers and what came of it, behind the find_customers switch.
    Route::post('/runs/{run}/plan', [CustomerTryController::class, 'plan'])->middleware('throttle:30,1,business.processes.run')->name('.run.try-plan');
    Route::post('/runs/{run}/figures', [CustomerTryController::class, 'figures'])->middleware('throttle:30,1,business.processes.run')->name('.run.try-figures');
    Route::post('/runs/{run}/stopped', [CustomerTryController::class, 'stopped'])->middleware('throttle:30,1,business.processes.run')->name('.run.try-stopped');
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
    Route::post('/{process}/repeat', [WeekController::class, 'repeat'])->middleware('throttle:20,1,business.processes.write')->name('.repeat');
    Route::post('/{process}/repeat/start', [WeekController::class, 'start'])->middleware('throttle:20,1,business.processes.write')->name('.repeat.start');
    Route::post('/{process}/repeat/skip', [WeekController::class, 'skip'])->middleware('throttle:20,1,business.processes.write')->name('.repeat.skip');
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
Route::post('/inbox/{enquiry:uuid}/solved', [EnquiryController::class, 'solved'])->middleware('throttle:20,1,enquiry.reply')->name('inbox.solved');
Route::prefix('/business/{team:uuid}/inbox')->name('business.inbox')->controller(BusinessInboxController::class)->group(function () {
    Route::get('/', 'index');
    // Before /{enquiry}, so none of these is read as one.
    Route::controller(SalesPipelineController::class)->group(function () {
        Route::get('/sales', 'index')->name('.sales');
        Route::get('/sales/add', 'create')->name('.sales.add');
        Route::post('/sales', 'store')->middleware('throttle:30,1,enquiry.sales')->name('.sales.store');
        Route::post('/{enquiry:uuid}/sale', 'update')->middleware('throttle:30,1,enquiry.sales')->name('.sale');
        Route::post('/{enquiry:uuid}/clear', 'clear')->middleware('throttle:20,1,enquiry.sales')->name('.clear');
    });
    Route::post('/answer-times', 'answerTimes')->middleware('throttle:20,1,enquiry.update')->name('.answer-times');
    Route::get('/{enquiry:uuid}', 'show')->name('.show');
    Route::post('/{enquiry:uuid}/reply', 'reply')->middleware('throttle:30,1,enquiry.business.reply')->name('.reply');
    Route::post('/{enquiry:uuid}', 'update')->middleware('throttle:30,1,enquiry.update')->name('.update');
    Route::post('/{enquiry:uuid}/process', 'startProcess')->middleware('throttle:20,1,enquiry.process')->name('.process');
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
