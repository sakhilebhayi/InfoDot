<?php

use App\Http\Controllers\DidItWorkController;
use App\Http\Controllers\ExpertiseSharingController;
use App\Http\Controllers\LibraryEntryController;
use App\Http\Controllers\PointsController;
use App\Http\Controllers\TopicSuggestionsController;
use App\Http\Controllers\UxFrictionController;
use App\Livewire\Moderation\Library as ModerationLibrary;
use App\Livewire\Moderation\Queue as ModerationQueue;
use App\Livewire\Moderation\Topics as ModerationTopics;
use Illuminate\Support\Facades\Route;

/*
 * Dot Points, and moderation of reports, appeals and the audit trail.
 * Loaded from routes/web.php, inside the signed-in group. Order matters: keep routes where they are.
 */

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
Route::get('/moderation/results', [DidItWorkController::class, 'totals'])->middleware(['moderator', 'throttle:30,1,moderation.results'])->name('moderation.results');
Route::get('/moderation/topics', ModerationTopics::class)->middleware('moderator')->name('moderation.topics');
// The Verified library desk: Dot.Brain's recommendations, the entries, and adding one by reference.
Route::get('/moderation/library', ModerationLibrary::class)->middleware('moderator')->name('moderation.library');
Route::post('/moderation/library', [LibraryEntryController::class, 'store'])->middleware(['moderator', 'throttle:30,1,moderation.library.add'])->name('moderation.library.add');
