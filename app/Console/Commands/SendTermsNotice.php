<?php

namespace App\Console\Commands;

use App\Mail\TermsChangedMail;
use App\Models\User;
use App\Services\Terms\TermsNotices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Emails existing members about the new terms. Without an option it only counts. `--sample` sends one copy to the platform administrators.
 * `--send` emails the members, at most `--limit` in a run, and never the same person twice. It is not on the schedule: a person runs it.
 */
class SendTermsNotice extends Command
{
    protected $signature = 'terms:notice {--send : Email the members} {--sample : Email one copy to the platform administrators only} {--limit=100 : The most emails in one run}';

    protected $description = 'Tell existing members that the terms changed (shows the numbers unless told to send)';

    public function handle(TermsNotices $notices): int
    {
        if ($this->option('sample')) {
            $admins = User::query()->where('is_platform_admin', true)->whereNotNull('email_verified_at')->get();
            foreach ($admins as $admin) {
                Mail::to($admin->email)->sendNow(new TermsChangedMail($admin, $notices->appliesOn()));
            }
            $this->info('Sample sent to '.$admins->count().' platform administrator(s). No member was emailed.');

            return self::SUCCESS;
        }

        $lock = Cache::lock('terms:notice', 3600);
        if (! $lock->get()) {
            $this->error('Another run is busy.');

            return self::FAILURE;
        }

        try {
            return $this->emailMembers($notices);
        } finally {
            $lock->release();
        }
    }

    private function emailMembers(TermsNotices $notices): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $ready = $sent = $failed = 0;
        $left = [];

        foreach ($notices->waiting()->lazyById(200) as $user) {
            if (($why = $notices->obstacle($user)) !== null) {
                $left[$why] = ($left[$why] ?? 0) + 1;

                continue;
            }
            $ready++;
            if ($this->option('send') && $sent + $failed < $limit) {
                $notices->send($user) ? $sent++ : $failed++;
            }
        }

        foreach ($left as $why => $count) {
            $this->line("Cannot be emailed, {$why}: {$count}");
        }
        if (! $this->option('send')) {
            $this->info("{$ready} member(s) would be emailed. Nothing was sent.");

            return self::SUCCESS;
        }
        $this->info("Sent: {$sent}. Failed: {$failed}. Still to do: ".($ready - $sent).'.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
