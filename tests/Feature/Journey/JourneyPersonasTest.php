<?php

namespace Tests\Feature\Journey;

use App\Mail\JourneyMail;
use App\Models\Enquiry;
use App\Models\JourneyEmail;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Journey\BusinessFacts;
use App\Services\Journey\Journey;
use App\Services\Journey\JourneyKnowledge;
use App\Services\Journey\JourneyMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The six people the brief names, each run through the journey, the knowledge order, the recommendations and the emails, to check each gets the
 * journey that fits them and not a generic one.
 */
class JourneyPersonasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        Mail::fake();
        config(['journey_mail.enabled' => true]);
    }

    private function person(array $user, array $profile): array
    {
        $u = User::factory()->create($user + ['email_verified_at' => now()->subDays(15), 'created_at' => now()->subDays(15), 'last_active_at' => now()->subDays(1)]);
        $team = Team::factory()->create(['user_id' => $u->id, 'personal_team' => false, 'name' => 'Persona Co']);
        $u->forceFill(['current_team_id' => $team->id])->save();
        TeamProfile::forceCreate(['team_id' => $team->id] + $profile);

        return [$u->fresh(), $team];
    }

    private function states(User $u): array
    {
        return collect(Journey::for($u)['stages'])->pluck('state', 'key')->all();
    }

    public function test_a_first_time_entrepreneur_gets_startup_guidance_not_operations(): void
    {
        [$u] = $this->person([], ['stage' => 'idea', 'offering' => 'undecided', 'challenges' => ['idea'], 'visibility' => 'private']);

        $s = $this->states($u);
        $this->assertNotSame('skipped', $s['planning']);
        $this->assertSame('finding-a-business-idea', JourneyKnowledge::for($u)[0]['slug']);
        $this->assertSame('profile', Journey::for($u)['next']['stage']);
    }

    public function test_a_new_business_owner_is_told_to_make_the_page_ready(): void
    {
        [$u, $team] = $this->person([], ['stage' => 'starting', 'offering' => 'products', 'challenges' => ['customers'], 'visibility' => 'private']);

        $keys = array_column(BusinessFacts::recommendations($team, BusinessFacts::for($team)), 'key');
        $this->assertContains('public', $keys);
        $this->assertContains('products', $keys);
        $this->assertNotContains('reply', $keys);
        $this->assertNotSame('skipped', $this->states($u)['planning']);
    }

    public function test_an_operating_business_skips_startup_planning_and_sees_its_enquiries(): void
    {
        [$u, $team] = $this->person([], ['stage' => 'running', 'offering' => 'services', 'challenges' => ['finances'], 'visibility' => 'public', 'accepts_enquiries' => true, 'products_services' => 'Boreholes']);
        Enquiry::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'subject' => 'Quote', 'category' => 'general', 'status' => Enquiry::NEW, 'created_at' => now()->subDays(2)]);

        $s = $this->states($u);
        $this->assertSame('skipped', $s['planning']);
        $this->assertSame('done', $s['customers']);
        $this->assertSame('reply', BusinessFacts::recommendations($team, BusinessFacts::for($team))[0]['key']);
        $this->assertSame('financial-management', JourneyKnowledge::for($u)[0]['slug']);
    }

    public function test_an_established_business_is_not_pointed_at_startup_lessons_first(): void
    {
        [$u] = $this->person([], ['stage' => 'established', 'offering' => 'both', 'challenges' => ['expansion', 'employees'], 'visibility' => 'public']);

        $top = array_slice(array_column(JourneyKnowledge::for($u), 'slug'), 0, 2);
        $this->assertEqualsCanonicalizing(['business-expansion', 'hiring-and-managing-people'], $top);
        $this->assertSame('skipped', $this->states($u)['planning']);
    }

    public function test_a_returning_user_who_never_finished_gets_one_email_naming_the_real_step(): void
    {
        [$u] = $this->person(['email_verified_at' => now()->subDays(25), 'created_at' => now()->subDays(25), 'last_active_at' => now()->subDays(10)], ['visibility' => 'private']);
        foreach (['profile_24h', 'profile_120h'] as $step) {
            JourneyEmail::create(['user_id' => $u->id, 'sequence' => 'profile', 'step' => $step, 'status' => 'sent', 'sent_at' => now()->subDays(20)]);
        }

        // The next step is the first line of the one list of work, so the list is open, as on the live site.
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'work_list', 'continue'])->update(['state' => 'available']);
        $sent = collect(app(JourneyMailer::class)->run())->where('user', $u->id)->first();
        $this->assertSame('stalled_profile', $sent['step']);
        Mail::assertSent(JourneyMail::class, fn (JourneyMail $m) => $m->copy['item']['title'] === 'Finish the company page');
    }

    public function test_an_inactive_user_is_welcomed_back_once_and_not_chased_before_30_days(): void
    {
        config(['journey_mail.sequences.inactive.enabled' => true]);
        [$quiet] = $this->person(['email_verified_at' => now()->subDays(120), 'created_at' => now()->subDays(120), 'last_active_at' => now()->subDays(40)], ['visibility' => 'private']);
        [$recent] = $this->person(['email_verified_at' => now()->subDays(120), 'created_at' => now()->subDays(120), 'last_active_at' => now()->subDays(20)], ['visibility' => 'private']);

        $sent = collect(app(JourneyMailer::class)->run());
        $this->assertSame('inactive_30d', $sent->firstWhere('user', $quiet->id)['step']);
        $this->assertNotSame('inactive', $sent->firstWhere('user', $recent->id)['sequence'] ?? null, 'only the stalled email is due at 20 days');
        $this->assertSame([], collect(app(JourneyMailer::class)->run())->where('user', $quiet->id)->all(), 'never twice');
    }
}
