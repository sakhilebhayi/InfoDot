<?php

namespace App\Console\Commands;

use App\Models\SupportEnquiry;
use App\Services\Support\SupportMailer;
use App\Services\Support\SupportRouting;
use Illuminate\Console\Command;

/** Sends again the support emails that did not go (the enquiry itself is already safe). Gives up on one after ten tries or a week. */
class SupportRetryMail extends Command
{
    protected $signature = 'support:retry-mail';

    protected $description = 'Send again the emails of support enquiries that could not be sent the first time';

    public function handle(SupportMailer $mailer, SupportRouting $routing): int
    {
        $sent = 0;

        SupportEnquiry::query()
            ->where('created_at', '>', now()->subDays(7))
            ->where('mail_attempts', '<', 10)
            ->where(fn ($q) => $q->whereIn('department_mail', ['pending', 'failed'])->orWhereIn('confirmation_mail', ['pending', 'failed'])->orWhere('department_mail', 'unrouted'))
            ->orderBy('id')->limit(50)->get()
            ->each(function (SupportEnquiry $e) use ($mailer, $routing, &$sent) {
                // "unrouted" is only worth trying again once a mailbox has been set for the team.
                if ($e->department_mail === 'unrouted' && $e->confirmation_mail === 'sent' && $routing->recipient($e->routed_to) === null) {
                    return;
                }
                if ($e->department_mail === 'unrouted') {
                    $e->forceFill(['department_mail' => 'pending'])->save();
                }
                $mailer->deliver($e);
                $sent++;
            });

        $this->info("Tried {$sent} enquiries.");

        return self::SUCCESS;
    }
}
