<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\PlatformStatusController;
use App\Http\Controllers\SeminarsController;
use App\Http\Controllers\TopicsController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * The outside pages: home, about, contact, help, status and the legal pages.
 * Loaded from routes/web.php. Order matters: keep routes where they are.
 */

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
// Topics: browse questions and solutions by subject. Open to everyone (owner, 2026-12-15): a visitor who is not signed in sees only what is
// shared with everyone, page by page (App\Support\Knowledge\PublicTopics); a signed-in member sees the topic pages as before.
Route::get('/topics', [TopicsController::class, 'index'])->middleware('throttle:120,1,topics')->name('topics');
Route::get('/topics/{topic}', [TopicsController::class, 'show'])->middleware('throttle:120,1,topics.show')->name('topics.show');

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
