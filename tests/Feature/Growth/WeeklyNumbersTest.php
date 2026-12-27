<?php

namespace Tests\Feature\Growth;

use App\Mail\WeeklyNumbersMail;
use App\Models\Questions;
use App\Models\Team;
use App\Models\User;
use App\Services\Growth\WeeklyNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The weekly numbers (market brief, 2026-12-15): last complete week, the week before and in all, by email every Monday. */
class WeeklyNumbersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);
    }

    /** @return array<string, array{week: int, before: int, total: int}> */
    private function rows(): array
    {
        $report = app(WeeklyNumbers::class)->report();

        return collect($report['rows'])->keyBy('key')->map(fn (array $r) => ['week' => $r['week'], 'before' => $r['before'], 'total' => $r['total']])->all();
    }

    public function test_it_counts_the_last_complete_week_the_week_before_and_in_all(): void
    {
        // Wednesday 16 Dec 2026, so last week is Monday 7 to Sunday 13 December (South African time).
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Africa/Johannesburg'));
        $last = User::factory()->create(['created_at' => CarbonImmutable::parse('2026-12-09 12:00'), 'email_verified_at' => CarbonImmutable::parse('2026-12-09 12:05')]);
        User::factory()->create(['created_at' => CarbonImmutable::parse('2026-12-02 12:00'), 'email_verified_at' => null]);
        User::factory()->create(['created_at' => CarbonImmutable::parse('2026-12-15 12:00'), 'email_verified_at' => null]);
        Team::factory()->create(['user_id' => $last->id, 'personal_team' => false, 'created_at' => CarbonImmutable::parse('2026-12-10 09:00')]);
        DB::table('user_login_days')->insert([['user_id' => $last->id, 'day' => '2026-12-09'], ['user_id' => $last->id, 'day' => '2026-12-11']]);

        $report = app(WeeklyNumbers::class)->report();
        $this->assertSame('2026-12-07', $report['from']->toDateString());
        $this->assertSame('2026-12-13', $report['to']->toDateString());

        $rows = $this->rows();
        $this->assertSame(['week' => 1, 'before' => 1, 'total' => 3], $rows['accounts']);
        $this->assertSame(1, $rows['verified']['week']);
        $this->assertSame(1, $rows['signed_in']['week'], 'a person who signed in on two days counts once');
        $this->assertSame(1, $rows['businesses']['week']);
        $this->assertSame(['week' => 0, 'before' => 0, 'total' => 0], $rows['runs_finished']);
    }

    public function test_the_official_account_is_not_counted_as_a_member(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Africa/Johannesburg'));
        $official = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $member = User::factory()->create();
        foreach ([$official, $member] as $user) {
            Questions::withoutSyncingToSearch(fn () => Questions::create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'question' => 'Who signs off a refund?', 'description' => 'x', 'status' => 0]));
        }

        $this->assertSame(1, $this->rows()['questions']['total']);
    }

    public function test_the_email_goes_once_a_week_to_platform_administrators_only(): void
    {
        Mail::fake();
        $admin = $this->admin();
        User::factory()->create(['email_verified_at' => now()]);
        User::factory()->create(['is_platform_admin' => true, 'email_verified_at' => null]);

        $this->artisan('growth:weekly-numbers')->assertSuccessful();
        $this->artisan('growth:weekly-numbers')->expectsOutputToContain('Already sent')->assertSuccessful();

        Mail::assertSent(WeeklyNumbersMail::class, 1);
        Mail::assertSent(WeeklyNumbersMail::class, fn (WeeklyNumbersMail $mail) => $mail->hasTo($admin->email));
    }

    public function test_the_email_reads_as_plain_numbers(): void
    {
        $text = (new WeeklyNumbersMail(app(WeeklyNumbers::class)->report()))->render();

        $this->assertStringContainsString('Processes adopted', $text);
        $this->assertStringContainsString('Process runs finished', $text);
        $this->assertStringContainsString('or more after sign-up', $text);
        $this->assertStringContainsString(route('admin.growth'), $text);
    }

    public function test_a_dry_run_sends_nothing(): void
    {
        Mail::fake();
        $this->admin();

        $this->artisan('growth:weekly-numbers --dry-run')->expectsOutputToContain('Processes adopted')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_it_runs_while_only_essential_cron_runs_and_is_on_the_overview(): void
    {
        $this->assertContains('growth:weekly-numbers', config('dot_cron.essential'));

        $this->actingAs($this->admin())->get('/admin/growth')->assertOk()
            ->assertSee('Last week,')
            ->assertSee('Processes adopted')
            ->assertSee('Answers from members');
    }
}
