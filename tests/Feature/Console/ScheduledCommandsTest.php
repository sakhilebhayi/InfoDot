<?php

namespace Tests\Feature\Console;

use App\Models\EmailSuppression;
use App\Services\Connect\EventOutbox;
use App\Services\Journey\JourneyMailer;
use App\Services\Knowledge\InAppNotices;
use App\Services\Licensing\LicenceReminders;
use App\Services\Notifications\NoticeDigests;
use App\Services\Points\RewardOutbox;
use App\Services\Seminars\SeminarService;
use App\Services\Ux\FrictionReport;
use App\Services\Ux\UxSignals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Refactoring Phase 4b: the eleven small console commands, most of them scheduled, that had no test of their own. Each
 * hands its work to a service that has its own tests, so the service is a stand-in here: this pins what each command
 * passes on, the switch it checks first, and the line it prints. Nothing is sent and no outside service is called.
 */
class ScheduledCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_outboxes_pass_their_limit_and_say_how_many_went(): void
    {
        $this->mock(RewardOutbox::class, fn (MockInterface $m) => $m->shouldReceive('flush')->once()->with(50)->andReturn(3));
        $this->artisan('points:flush-outbox')->expectsOutput('Delivered 3 event(s).')->assertSuccessful();

        $this->mock(RewardOutbox::class, fn (MockInterface $m) => $m->shouldReceive('flush')->once()->with(7)->andReturn(0));
        $this->artisan('points:flush-outbox', ['--limit' => '7'])->expectsOutput('Delivered 0 event(s).')->assertSuccessful();
    }

    public function test_connect_events_are_sent_only_while_dot_connect_is_on(): void
    {
        config(['connect.enabled' => false]);
        $this->mock(EventOutbox::class, fn (MockInterface $m) => $m->shouldNotReceive('flush'));
        $this->artisan('connect:flush-events')->expectsOutput('Dot Connect is switched off; nothing to send.')->assertSuccessful();

        config(['connect.enabled' => true]);
        $this->mock(EventOutbox::class, fn (MockInterface $m) => $m->shouldReceive('flush')->once()->with(20)->andReturn(2));
        $this->artisan('connect:flush-events', ['--limit' => '20'])->expectsOutput('Delivered 2 event(s).')->assertSuccessful();
    }

    public function test_seminar_payments_and_reminders_report_their_counts(): void
    {
        $this->mock(SeminarService::class, function (MockInterface $m) {
            $m->shouldReceive('expireHolds')->once()->andReturn(2);
            $m->shouldReceive('retryRefunds')->once()->andReturn(1);
            $m->shouldReceive('sendReminders')->once()->andReturn(5);
        });

        $this->artisan('seminars:sweep-payments')->expectsOutput('Released 2 hold(s); retried 1 refund(s).')->assertSuccessful();
        $this->artisan('seminars:remind')->expectsOutput('Sent 5 reminder(s).')->assertSuccessful();
    }

    public function test_notices_are_pruned_with_at_least_one_day_kept(): void
    {
        $this->mock(InAppNotices::class, function (MockInterface $m) {
            $m->shouldReceive('prune')->once()->with(90, 365)->andReturn(4);
            $m->shouldReceive('prune')->once()->with(30, 200)->andReturn(1);
            $m->shouldReceive('prune')->once()->with(1, 1)->andReturn(0);
        });

        $this->artisan('notices:prune')->expectsOutput('Removed 4 old notification(s).')->assertSuccessful();
        $this->artisan('notices:prune', ['--read-days' => '30', '--any-days' => '200'])->expectsOutput('Removed 1 old notification(s).')->assertSuccessful();
        $this->artisan('notices:prune', ['--read-days' => '0', '--any-days' => '-5'])->expectsOutput('Removed 0 old notification(s).')->assertSuccessful();
    }

    public function test_the_notice_digest_and_licence_reminders_report_their_counts(): void
    {
        $this->mock(NoticeDigests::class, fn (MockInterface $m) => $m->shouldReceive('run')->once()->andReturn(6));
        $this->artisan('notices:digest')->expectsOutput('Summaries sent: 6')->assertSuccessful();

        $this->mock(LicenceReminders::class, fn (MockInterface $m) => $m->shouldReceive('run')->once()
            ->andReturn(['renewal' => 1, 'payment' => 2, 'shortfall' => 3, 'grandfather' => 4]));
        $this->artisan('licence:remind')->expectsOutput('Sent 1 renewal, 2 payment, 3 shortfall and 4 free-period reminder(s).')->assertSuccessful();
    }

    public function test_journey_mail_sends_only_when_switched_on_and_a_dry_run_always_lists(): void
    {
        config(['journey_mail.enabled' => false]);
        $this->mock(JourneyMailer::class, fn (MockInterface $m) => $m->shouldNotReceive('run'));
        $this->artisan('journey:mail')->expectsOutput('Journey emails are switched off (JOURNEY_MAIL_ENABLED). Use --dry-run to see what would go.')->assertSuccessful();

        $rows = [['user' => 12, 'sequence' => 'verification', 'step' => 1], ['user' => 15, 'sequence' => 'profile', 'step' => 2]];
        $this->mock(JourneyMailer::class, fn (MockInterface $m) => $m->shouldReceive('run')->once()->with(true)->andReturn($rows));
        $this->artisan('journey:mail', ['--dry-run' => true])
            ->expectsTable(['User id', 'Sequence', 'Step'], [[12, 'verification', 1], [15, 'profile', 2]])
            ->expectsOutput('Would send 2 email(s).')->assertSuccessful();

        config(['journey_mail.enabled' => true]);
        $this->mock(JourneyMailer::class, fn (MockInterface $m) => $m->shouldReceive('run')->once()->with(false)->andReturn([]));
        $this->artisan('journey:mail')->expectsOutput('Sent 0 email(s).')->assertSuccessful();
    }

    public function test_an_address_is_suppressed_once_in_lower_case_with_a_known_reason(): void
    {
        $this->artisan('journey:suppress', ['email' => '  Person@Example.TEST ', 'reason' => 'bounce'])->expectsOutput('Added.')->assertSuccessful();
        $this->assertSame('bounce', EmailSuppression::where('email', 'person@example.test')->value('reason'));

        $this->artisan('journey:suppress', ['email' => 'person@example.test', 'reason' => 'nonsense'])->assertSuccessful();
        $this->assertSame(1, EmailSuppression::count());
        $this->assertSame('manual', EmailSuppression::where('email', 'person@example.test')->value('reason'));

        $this->artisan('journey:suppress', ['email' => 'other@example.test'])->assertSuccessful();
        $this->assertSame('manual', EmailSuppression::where('email', 'other@example.test')->value('reason'));
    }

    public function test_ux_signal_counts_are_pruned_with_the_days_given_or_the_default(): void
    {
        $this->mock(UxSignals::class, function (MockInterface $m) {
            $m->shouldReceive('prune')->once()->with(null)->andReturn(8);
            $m->shouldReceive('prune')->once()->with(30)->andReturn(0);
        });

        $this->artisan('ux:prune')->expectsOutput('Removed 8 old count row(s).')->assertSuccessful();
        $this->artisan('ux:prune', ['--days' => '30'])->expectsOutput('Removed 0 old count row(s).')->assertSuccessful();
    }

    public function test_the_friction_report_warns_when_signals_are_off_and_lists_each_finding(): void
    {
        config(['ux.rules.min_events' => 25]);
        $empty = ['from' => '2026-11-28', 'to' => '2026-12-11', 'totals' => ['events' => 0, 'routes' => 0], 'findings' => []];
        $this->mock(UxSignals::class, fn (MockInterface $m) => $m->shouldReceive('enabled')->andReturn(false));
        $this->mock(FrictionReport::class, fn (MockInterface $m) => $m->shouldReceive('build')->once()->with(14)->andReturn($empty));

        $this->artisan('ux:friction')
            ->expectsOutput('Interaction signals are off (UX_SIGNALS is not true), so there is nothing new to read.')
            ->expectsOutput('Friction findings 2026-11-28 to 2026-12-11: 0 counted events on 0 routes.')
            ->expectsOutput('No rule fired. (A rule needs at least 25 observations before it says anything.)')
            ->assertSuccessful();

        $report = ['from' => '2026-12-05', 'to' => '2026-12-11', 'totals' => ['events' => 120, 'routes' => 3], 'findings' => [
            ['route' => 'questions.create', 'rule' => 'abandon', 'events' => 30, 'of' => 80, 'rate' => 0.375, 'previous_rate' => 0.25, 'change' => 'worse', 'confidence' => 'medium'],
            ['route' => 'teams.show', 'rule' => 'error', 'events' => 5, 'of' => 40, 'rate' => 0.125, 'previous_rate' => null, 'change' => null, 'confidence' => 'low'],
        ]];
        $this->mock(UxSignals::class, fn (MockInterface $m) => $m->shouldReceive('enabled')->andReturn(true));
        $this->mock(FrictionReport::class, fn (MockInterface $m) => $m->shouldReceive('build')->once()->with(7)->andReturn($report));

        $this->artisan('ux:friction', ['--days' => '7'])
            ->doesntExpectOutput('Interaction signals are off (UX_SIGNALS is not true), so there is nothing new to read.')
            ->expectsOutput('Friction findings 2026-12-05 to 2026-12-11: 120 counted events on 3 routes.')
            ->expectsTable(['Route', 'Rule', 'Events', 'Of', 'Rate', 'Before', 'Change', 'Trust'], [
                ['questions.create', 'abandon', 30, 80, '37.5%', '25.0%', 'worse', 'medium'],
                ['teams.show', 'error', 5, 40, '12.5%', '-', '-', 'low'],
            ])
            ->assertSuccessful();
    }
}
