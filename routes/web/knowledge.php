<?php

use App\Http\Controllers\AchievementsController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthorContentController;
use App\Http\Controllers\DigestConsentController;
use App\Http\Controllers\Knowledge\PickerController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\NoticesController;
use App\Http\Controllers\NotificationPreferencesController;
use App\Http\Controllers\ReputationController;
use App\Http\Controllers\ReputationRingsController;
use App\Http\Controllers\SeminarInvoicesController;
use App\Http\Controllers\SeminarModerationController;
use App\Http\Controllers\SeminarP2pController;
use App\Http\Controllers\SeminarPaymentsModerationController;
use App\Http\Controllers\SeminarPayoutsController;
use App\Http\Controllers\SeminarRoomController;
use App\Http\Controllers\SeminarsController;
use App\Http\Controllers\SupportEnquiriesController;
use App\Http\Controllers\TermsNoticeController;
use App\Http\Controllers\TopicAssignmentController;
use App\Http\Middleware\ExplainFailedUpload;
use Illuminate\Support\Facades\Route;

/*
 * Questions, solutions, topics, the verified library, profiles, reputation and notifications.
 * Loaded from routes/web.php, inside the signed-in group. Order matters: keep routes where they are.
 */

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
Route::post('/digest/answer', [DigestConsentController::class, 'answer'])->middleware('throttle:20,1,digest.answer')->name('digest.answer');
Route::post('/terms/notice/close', [TermsNoticeController::class, 'close'])->middleware('throttle:20,1,terms.notice')->name('terms.notice.close');
Route::post('/notifications/read-all', [NoticesController::class, 'readAll'])->middleware('throttle:20,1,notices.read-all')->name('notices.read-all');
Route::post('/notifications/preference', [NoticesController::class, 'preference'])->middleware('throttle:20,1,notices.preference')->name('notices.preference');
