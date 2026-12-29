<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refactoring Phase 2d, from ProcessService: looking after a process in use: taking it out of use and back, who owns it, and when it comes
 * up for review. Permission checks are the caller's (see ProcessAccess).
 */
final class ProcessUpkeep
{
    public function __construct(private ProcessAccess $access, private InAppNotices $notices) {}

    public function retire(BusinessProcess $process, User $user): void
    {
        DB::transaction(function () use ($process, $user) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isApproved()) {
                throw ValidationException::withMessages(['process' => 'Only a process in use can be retired.']);
            }

            $process->update(['status' => BusinessProcess::RETIRED, 'retired_at' => now()]);
            BusinessProcessEvent::record($process, $user, 'retired');
        });
    }

    public function restore(BusinessProcess $process, User $user): void
    {
        DB::transaction(function () use ($process, $user) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isRetired()) {
                return;
            }

            $process->update(['status' => BusinessProcess::APPROVED, 'retired_at' => null]);
            BusinessProcessEvent::record($process, $user, 'restored');
        });
    }

    /** Who owns the process, its category and how often it comes up for review. */
    public function saveSettings(BusinessProcess $process, User $user, ?User $owner, ?int $reviewMonths, ?string $category): void
    {
        if ($owner !== null && ! $this->access->drafts($owner, $process->team)) {
            throw ValidationException::withMessages(['owner_id' => 'Choose the owner, an administrator or a manager of this business.']);
        }

        DB::transaction(function () use ($process, $user, $owner, $reviewMonths, $category) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();
            $changedMonths = $reviewMonths !== $process->review_months;

            $process->update([
                'owner_id' => $owner?->id,
                'category' => $category,
                'review_months' => $reviewMonths,
                'next_review_on' => $reviewMonths === null ? null
                    : ($changedMonths || $process->next_review_on === null ? Rhythm::today()->addMonthsNoOverflow($reviewMonths) : $process->next_review_on),
            ]);

            BusinessProcessEvent::record($process, $user, 'settings_saved', ['owner' => $owner?->id, 'review_months' => $reviewMonths]);
        });
    }

    /** The process was looked at and still describes the work: the next review moves on by the interval. */
    public function markReviewed(BusinessProcess $process, User $user): void
    {
        DB::transaction(function () use ($process, $user) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            if (! $process->isApproved() || $process->review_months === null) {
                return;
            }

            $process->update(['next_review_on' => Rhythm::today()->addMonthsNoOverflow($process->review_months)]);
            BusinessProcessEvent::record($process, $user, 'reviewed');
        });
    }

    /**
     * Each process in use whose review date has come: its owner is told once for that date (the business owner when the process has
     * no owner, or its owner has left). Returns how many were told.
     */
    public function sendReviewReminders(): int
    {
        $sent = 0;

        BusinessProcess::with('team')->where('status', BusinessProcess::APPROVED)->whereNotNull('next_review_on')
            ->whereDate('next_review_on', '<=', Rhythm::today())
            ->chunkById(200, function ($processes) use (&$sent) {
                foreach ($processes as $process) {
                    $owner = $process->owner_id ? User::find($process->owner_id) : null;
                    if ($owner === null || ! $this->access->drafts($owner, $process->team)) {
                        $owner = User::find($process->team->user_id);
                    }

                    $ref = "pr:{$process->id}:".$process->next_review_on->format('Ymd');
                    $sent += (int) $this->notices->record(UserNotice::PROCESS_REVIEW_DUE, $owner, 'process', $process->id, $ref);
                }
            });

        return $sent;
    }
}
