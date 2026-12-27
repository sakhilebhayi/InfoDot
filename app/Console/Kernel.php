<?php

namespace App\Console;

use App\Services\Ops\OpsCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Contribution events waiting for the Dot Points ledger (retried with growing delays; see RewardOutbox).
        // Proof that the scheduler is running (read by /ready), and a check for failures that used to be silent.
        $schedule->call(fn () => app(OpsCheck::class)->beat())->name('ops-heartbeat')->everyMinute();
        $schedule->command('ops:check')->everyFifteenMinutes()->withoutOverlapping(30)->onOneServer();
        // The host has no error tracker: this emails OPS_ALERT_ADDRESS when the log gains errors or a check fails (one email an hour at most).
        $schedule->command('ops:alert')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('attachments:prune')->dailyAt('03:35')->withoutOverlapping(30)->onOneServer();
        $schedule->command('business:verifications')->dailyAt('03:45')->withoutOverlapping(30)->onOneServer();
        $schedule->command('business:enquiry-follow-ups')->dailyAt('07:30')->withoutOverlapping(30)->onOneServer();
        $schedule->command('business:process-reviews')->dailyAt('07:35')->withoutOverlapping(30)->onOneServer();
        $schedule->command('onboarding:prune-imports')->dailyAt('03:55')->withoutOverlapping(30)->onOneServer();
        $schedule->command('journey:mail')->hourly()->withoutOverlapping(30)->onOneServer();
        $schedule->command('referrals:advance')->hourly()->withoutOverlapping(30)->onOneServer();
        $schedule->command('points:flush-outbox')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();

        // Emails people before some of their points lapse (the points service pulls no addresses; see the command).
        $schedule->command('points:deliver-expiry-warnings')->hourly()->withoutOverlapping(30)->onOneServer();

        // Opt-in summaries of what people earned in the last closed week (Monday) or month (the 1st). The first run is at
        // 08:00 app time; the later hourly runs the same day only let a failed send be retried (the service waits 1 h, 2 h,
        // 4 h, 8 h between attempts) and are harmless otherwise: a digest is never emailed twice.
        $schedule->command('points:deliver-digests week')->cron('0 8-23 * * 1')->withoutOverlapping(30)->onOneServer();
        $schedule->command('points:deliver-digests month')->cron('0 8-23 1 * *')->withoutOverlapping(30)->onOneServer();

        // Participation events waiting for Dot.Memory (only for people who opted in; retried with growing delays).
        $schedule->command('participation:flush-outbox')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();

        // In-app notifications: read ones go after 90 days, any after a year.
        // Advisory ring flags first, so the score recalculation that follows already reflects what is open.
        $schedule->command('reputation:detect-rings')->dailyAt('03:10')->withoutOverlapping(30)->onOneServer();
        $schedule->command('reputation:recalculate --resume --budget=80')->everyTenMinutes()->between('03:40', '06:40')->withoutOverlapping(30)->onOneServer();
        $schedule->command('seminars:invoice-commission')->monthlyOn(1, '04:15')->withoutOverlapping(30)->onOneServer();
        // R-76: not essential (payouts also happen whenever a gig is opened); runs only when full cron is restarted.
        $schedule->command('gigs:release-due')->everyFifteenMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('seminars:sweep-payments')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('seminars:prune')->dailyAt('03:50')->withoutOverlapping(30)->onOneServer();
        $schedule->command('seminars:remind')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
        // R-63: appointment reminders and the release of requests nobody answered.
        $schedule->command('booking:remind')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
        // R-64 phase 7: with a real queue (QUEUE_CONNECTION=database), a worker started every minute by the scheduler works through what is waiting and stops
        // when the queue is empty, so no always-on process is needed. It also runs while rows are still waiting after the setting went back to "sync", so
        // nothing queued earlier is stranded. With the default "sync" queue and an empty table there is nothing to do.
        $schedule->command('queue:work database --stop-when-empty --max-time=50 --tries=3 --timeout=60')->everyMinute()->withoutOverlapping(10)->onOneServer()->runInBackground()
            ->when(fn () => config('queue.default') !== 'sync' || (Schema::hasTable('jobs') && DB::table('jobs')->exists()));
        // The support desk: emails that did not go the first time are sent again (this sends mail, so it keeps running), and closed enquiries are removed after the retention period.
        $schedule->command('support:retry-mail')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('support:prune')->dailyAt('03:35')->withoutOverlapping(30)->onOneServer();
        // Last week's numbers to the platform administrators, Monday 08:00 South African time (market brief, 2026-12-15).
        $schedule->command('growth:weekly-numbers')->weeklyOn(1, '06:00')->withoutOverlapping(30)->onOneServer();
        $schedule->command('notices:digest')->dailyAt('07:30')->withoutOverlapping(30)->onOneServer();
        $schedule->command('booking:retention')->dailyAt('03:40')->withoutOverlapping(30)->onOneServer();
        $schedule->command('enquiries:clear-old-leads')->dailyAt('03:45')->withoutOverlapping(30)->onOneServer();
        $schedule->command('booking:expire-pending')->everyFifteenMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('seminars:award-hosts')->everyThirtyMinutes()->withoutOverlapping(30)->onOneServer();
        // Company invitations live 14 days; one that has been expired for 30 more is removed.
        $schedule->command('invitations:prune')->dailyAt('03:15')->withoutOverlapping(30)->onOneServer();
        $schedule->command('notices:prune')->dailyAt('03:20')->withoutOverlapping(30)->onOneServer();
        // R-72 (P-29): the database cache keeps expired rows until they are read again; remove them once a day.
        $schedule->call(fn () => config('cache.default') === 'database' && Schema::hasTable('cache')
            ? DB::table('cache')->where('expiration', '<', now()->getTimestamp())->delete() : 0)->name('cache:prune-expired')->dailyAt('03:05')->withoutOverlapping(30)->onOneServer();
        // Launch codes live for a minute and are deleted when redeemed; one that is never redeemed stayed in the table for
        // good (31 on the live site on 2026-11-13). Expired ones are removed an hour after they lapse.
        $schedule->command('sanctum:prune-expired --hours=1')->dailyAt('03:25')->withoutOverlapping(30)->onOneServer();

        // Interaction signal counts (R-12) are kept for the retention period only.
        $schedule->command('ux:prune')->dailyAt('03:30')->withoutOverlapping(30)->onOneServer();

        // What moderators decided about Dot.Brain's library recommendations, waiting to be reported to Dot.Memory (retried with growing delays).
        $schedule->command('library:flush-outcomes')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();

        // R-81 Dot Connect: people and company changes waiting to be told to the platforms (retried with growing delays, see EventOutbox).
        // In the essential list (owner decision 2 of the R-81 assessment): without it a platform that was down when a person was removed
        // would never hear.
        $schedule->command('connect:flush-events')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();
        // Knowledge to execution Phase 3: process steps waiting to reach their Dot platform, and a check on the ones still open there.
        $schedule->command('processes:sync-work')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();

        // Entitlement changes waiting to be told to their platform (R-50; retried with growing delays, see EntitlementOutbox).
        $schedule->command('platforms:flush-outbox')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();
        // Trials, dated complimentary grants and grace periods that have run out (R-50). Before the next outbox flush picks the changes up.
        $schedule->command('platforms:lifecycle')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();
        // Paid licence batches whose period or grace has run out, and the people who then lose or regain a licence (R-53).
        $schedule->command('licence:sweep')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
        // Renewal, failed-payment, shortfall and end-of-free-period reminders. Idempotent, so the hourly runs only retry a failed send.
        $schedule->command('licence:remind')->hourlyAt(20)->withoutOverlapping(30)->onOneServer();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
