<?php

namespace App\Console\Commands;

use App\Mail\WeeklyNumbersMail;
use App\Models\User;
use App\Services\Growth\WeeklyNumbers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Emails last week's numbers to every platform administrator with a confirmed email, once a week (Monday morning). A week already
 * sent is not sent again, so a second run the same week does nothing.
 */
class SendWeeklyNumbers extends Command
{
    protected $signature = 'growth:weekly-numbers {--dry-run : Show the numbers without sending}';

    protected $description = 'Email last week\'s growth numbers to the platform administrators';

    public function handle(WeeklyNumbers $numbers): int
    {
        $report = $numbers->report();

        if ($this->option('dry-run')) {
            $this->table(['Measure', 'Last week', 'Week before', 'In all'], array_map(fn (array $r) => [$r['label'], $r['week'], $r['before'], $r['total']], $report['rows']));

            return self::SUCCESS;
        }

        $key = 'growth.weekly-numbers.'.$report['from']->toDateString();
        if (Cache::has($key)) {
            $this->info('Already sent for this week.');

            return self::SUCCESS;
        }

        $recipients = User::query()->where('is_platform_admin', true)->whereNotNull('email_verified_at')->pluck('email');
        foreach ($recipients as $email) {
            Mail::to($email)->send(new WeeklyNumbersMail($report));
        }
        Cache::put($key, true, now()->addDays(14));
        $this->info('Sent to '.$recipients->count().' '.($recipients->count() === 1 ? 'administrator' : 'administrators').'.');

        return self::SUCCESS;
    }
}
