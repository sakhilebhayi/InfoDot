<?php

namespace App\Services\Support;

use App\Models\SupportEnquiry;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use Illuminate\Support\Facades\Log;

/**
 * The in-app side of the support desk: the bell and pop-ups for the person (we have it, InfoDot replied, its status changed) and for staff (a new
 * enquiry, a reply, an assignment). The emails are SupportMailer's; a notice never carries the message itself, only the reference. Nothing here
 * can fail the thing that raised it.
 */
final class SupportNotices
{
    public function __construct(private readonly InAppNotices $notices) {}

    /** A new enquiry: the person (if they have an account) hears it was received, and staff hear there is something to do. */
    public function received(SupportEnquiry $enquiry): void
    {
        $this->tell(UserNotice::SUPPORT_RECEIVED, $this->person($enquiry), $enquiry, 'received');

        foreach ($this->staffFor($enquiry) as $staff) {
            $this->tell(UserNotice::SUPPORT_NEW, $staff, $enquiry, 'new');
        }
    }

    public function staffReplied(SupportEnquiry $enquiry, int $messageId, ?User $actor): void
    {
        $this->tell(UserNotice::SUPPORT_REPLY, $this->person($enquiry), $enquiry, 'reply:'.$messageId, $actor);
    }

    public function personReplied(SupportEnquiry $enquiry, int $messageId, ?User $actor): void
    {
        foreach ($this->staffFor($enquiry) as $staff) {
            $this->tell(UserNotice::SUPPORT_PERSON_REPLIED, $staff, $enquiry, 'person:'.$messageId, $actor);
        }
    }

    public function statusChanged(SupportEnquiry $enquiry, int $eventId, ?User $actor): void
    {
        $this->tell(UserNotice::SUPPORT_STATUS, $this->person($enquiry), $enquiry, 'status:'.$eventId, $actor);
    }

    public function assigned(SupportEnquiry $enquiry, ?User $to, int $eventId, ?User $actor): void
    {
        $this->tell(UserNotice::SUPPORT_ASSIGNED, $to, $enquiry, 'assigned:'.$eventId, $actor);
    }

    /** The account the enquiry belongs to: the one it was sent from, or the one that owns its confirmed email address. */
    private function person(SupportEnquiry $enquiry): ?User
    {
        return $enquiry->user ?? User::where('email', $enquiry->email)->whereNotNull('email_verified_at')->first();
    }

    /** The assignee if there is one; otherwise every administrator who can open the desk. @return list<User> */
    private function staffFor(SupportEnquiry $enquiry): array
    {
        if ($enquiry->assigned_to !== null && ($assignee = User::find($enquiry->assigned_to)) && $assignee->isPlatformAdmin()) {
            return [$assignee];
        }

        return User::query()->where('is_platform_admin', true)->whereNotNull('email_verified_at')->get()
            ->filter(fn (User $u) => $u->isPlatformAdmin() && ! $u->isSuspended())->take(25)->values()->all();
    }

    private function tell(string $kind, ?User $recipient, SupportEnquiry $enquiry, string $ref, ?User $actor = null): void
    {
        try {
            $this->notices->record($kind, $recipient, 'support', $enquiry->id, $ref, $actor);
        } catch (\Throwable $e) {
            Log::warning('support.notice_failed', ['category' => 'notice', 'exception' => $e::class]);
        }
    }
}
