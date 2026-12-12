<?php

use App\Http\Controllers\Earn\CopyAndChallengeController;
use App\Http\Controllers\Earn\EarnController;
use App\Http\Controllers\Earn\PackReviewController;
use App\Http\Controllers\Earn\PartnerController;
use App\Http\Controllers\Earn\StarterKitController;
use App\Http\Controllers\Gigs\GigModerationController;
use App\Http\Controllers\Gigs\GigsController;
use App\Http\Controllers\TemplateReviewController;
use Illuminate\Support\Facades\Route;

/*
 * The gig board, Earn, business packs and their review queues.
 * Loaded from routes/web.php, inside the signed-in group. Order matters: keep routes where they are.
 */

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
