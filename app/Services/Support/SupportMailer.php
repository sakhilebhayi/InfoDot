<?php

namespace App\Services\Support;

use App\Mail\Support\Assigned;
use App\Mail\Support\EnquiryConfirmation;
use App\Mail\Support\EnquiryReceived;
use App\Mail\Support\PersonReplied;
use App\Mail\Support\StaffReplied;
use App\Mail\Support\StatusChanged;
use App\Models\SupportEnquiry;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The emails of the support desk. The enquiry is already saved when any of this runs, so a failure only changes what the enquiry says about its own
 * mail (`failed`), and the retry command and the desk's Send again button pick it up. Only the class of an error is kept, never its text (it can hold an address).
 */
final class SupportMailer
{
    public function __construct(private readonly SupportRouting $routing, private readonly SupportDesk $desk) {}

    /** Send whatever has not gone yet: the department's copy and the person's confirmation. */
    public function deliver(SupportEnquiry $enquiry): void
    {
        $enquiry->increment('mail_attempts');
        $problem = null;

        if ($enquiry->department_mail !== 'sent') {
            $to = $this->routing->recipient($enquiry->routed_to);

            if ($to === null) {
                $enquiry->forceFill(['department_mail' => 'unrouted'])->save();
            } else {
                $problem = $this->attempt($enquiry, 'department_mail', fn () => Mail::to($to)->sendNow(new EnquiryReceived($enquiry)));
            }
        }

        if ($enquiry->confirmation_mail !== 'sent') {
            $problem = $this->attempt($enquiry, 'confirmation_mail', fn () => Mail::to($enquiry->email)->sendNow(new EnquiryConfirmation($enquiry))) ?? $problem;
        }

        $enquiry->forceFill(['last_mail_problem' => $problem])->save();
        $this->desk->log($enquiry, null, $problem === null ? 'mail_sent' : 'mail_failed', $problem === null ? null : ['problem' => $problem]);
    }

    /** True when something still has to go (a failed send, or one never tried). */
    public function needsSending(SupportEnquiry $enquiry): bool
    {
        return in_array($enquiry->department_mail, ['pending', 'failed'], true) || in_array($enquiry->confirmation_mail, ['pending', 'failed'], true);
    }

    public function tellThePerson(SupportEnquiry $enquiry, SupportMessage $reply): bool
    {
        try {
            Mail::to($enquiry->email)->sendNow(new StaffReplied($enquiry, $reply));
            $reply->forceFill(['emailed_at' => now()])->save();

            return true;
        } catch (\Throwable $e) {
            Log::error('support.mail_failed', ['category' => 'mail', 'exception' => $e::class]);

            return false;
        }
    }

    /** Resolved and closed are emailed to the person; the other steps are in-app only. */
    public function tellStatus(SupportEnquiry $enquiry): void
    {
        if (! in_array($enquiry->status, [SupportEnquiry::RESOLVED, SupportEnquiry::CLOSED], true)) {
            return;
        }

        try {
            Mail::to($enquiry->email)->sendNow(new StatusChanged($enquiry));
        } catch (\Throwable $e) {
            Log::error('support.mail_failed', ['category' => 'mail', 'exception' => $e::class]);
        }
    }

    public function tellAssignee(SupportEnquiry $enquiry, ?User $assignee, ?User $actor): void
    {
        if ($assignee === null || $assignee->is($actor)) {
            return;
        }

        try {
            Mail::to($assignee->email)->sendNow(new Assigned($enquiry));
        } catch (\Throwable $e) {
            Log::error('support.mail_failed', ['category' => 'mail', 'exception' => $e::class]);
        }
    }

    public function tellStaff(SupportEnquiry $enquiry, SupportMessage $reply): void
    {
        $to = $enquiry->assignee->email ?? $this->routing->recipient($enquiry->routed_to);

        if ($to === null) {
            return;
        }

        try {
            Mail::to($to)->sendNow(new PersonReplied($enquiry, $reply));
        } catch (\Throwable $e) {
            Log::error('support.mail_failed', ['category' => 'mail', 'exception' => $e::class]);
        }
    }

    /** @param  \Closure(): mixed  $send */
    private function attempt(SupportEnquiry $enquiry, string $column, \Closure $send): ?string
    {
        try {
            $send();
            $enquiry->forceFill([$column => 'sent'])->save();

            return null;
        } catch (\Throwable $e) {
            Log::error('support.mail_failed', ['category' => 'mail', 'exception' => $e::class]);
            $enquiry->forceFill([$column => 'failed'])->save();

            return class_basename($e);
        }
    }
}
