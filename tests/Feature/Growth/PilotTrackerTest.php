<?php

namespace Tests\Feature\Growth;

use App\Models\BusinessProcessVersion;
use App\Models\PilotBusiness;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Growth\PilotProgress;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The first pilot (market brief, owner 2026-12-15): ten businesses through one process each, tracked in the Growth Centre. */
class PilotTrackerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);
    }

    private function publish(array $slugs): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->whereIn('slug', $slugs)->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function business(string $name, ?string $stage, ?User $owner = null): Team
    {
        $owner ??= User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => $name]);
        $team->profile()->updateOrCreate([], ['stage' => $stage]);

        return $team->fresh();
    }

    public function test_only_platform_administrators_see_and_change_the_pilot(): void
    {
        $team = $this->business('Pure Systems Group', 'running');
        $member = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($member)->get('/admin/growth/pilot')->assertForbidden();
        $this->actingAs($member)->post(route('admin.growth.pilot'), ['code' => $team->code])->assertForbidden();
        $this->assertSame(0, PilotBusiness::count());
    }

    public function test_a_business_is_added_by_its_code_and_gets_the_process_its_stage_suggests(): void
    {
        $this->publish(['invoicing-and-following-up', 'registering-the-business']);
        $admin = $this->admin();
        $trading = $this->business('Pure Systems Group', 'running');
        $idea = $this->business('Kasi Bakes', 'idea');

        $this->actingAs($admin)->post(route('admin.growth.pilot'), ['code' => strtolower($trading->code)])->assertRedirect(route('admin.growth', ['tab' => 'pilot']));
        $this->actingAs($admin)->post(route('admin.growth.pilot'), ['code' => $idea->code, 'note' => 'Call booked Thursday'])->assertRedirect();

        $rows = collect(app(PilotProgress::class)->rows())->keyBy(fn ($r) => $r['pilot']->team->name);
        $this->assertSame('invoicing-and-following-up', $rows['Pure Systems Group']['template']->slug);
        $this->assertSame('registering-the-business', $rows['Kasi Bakes']['template']->slug);
        $this->assertFalse($rows['Kasi Bakes']['chosen']);
        $this->assertSame('not_adopted', $rows['Kasi Bakes']['state']);

        $this->actingAs($admin)->get('/admin/growth/pilot')->assertOk()
            ->assertSee('Pure Systems Group')->assertSee('Call booked Thursday')->assertSee('Suggested by stage')->assertSee('0 of 2 finished.');
    }

    public function test_an_unknown_code_or_a_second_add_is_refused_with_a_reason(): void
    {
        $admin = $this->admin();
        $team = $this->business('Inkonia Tattooz', 'running');

        $this->actingAs($admin)->from('/admin/growth/pilot')->post(route('admin.growth.pilot'), ['code' => 'ZZZZ'])->assertSessionHasErrors(['code' => 'No business has the code ZZZZ. The code is on the business page, beside its name.']);
        $this->actingAs($admin)->post(route('admin.growth.pilot'), ['code' => $team->code]);
        $this->actingAs($admin)->from('/admin/growth/pilot')->post(route('admin.growth.pilot'), ['code' => $team->code])->assertSessionHasErrors(['code' => 'Inkonia Tattooz is already in the pilot.']);
        $this->assertSame(1, PilotBusiness::count());
    }

    public function test_progress_follows_the_business_from_adopting_to_finishing(): void
    {
        $this->publish(['invoicing-and-following-up']);
        $owner = User::factory()->create();
        $team = $this->business('Pure Systems Group', 'running', $owner);
        $owner->forceFill(['current_team_id' => $team->id])->save();
        PilotBusiness::create(['team_id' => $team->id]);
        $template = ProcessTemplate::where('slug', 'invoicing-and-following-up')->firstOrFail();
        $service = app(ProcessService::class);
        $state = fn () => app(PilotProgress::class)->rows()[0];

        $process = $service->createFromTemplate($team, $owner, $template);
        $this->assertSame('adopted', $state()['state']);

        $process = $service->approve(BusinessProcessVersion::where('process_id', $process->id)->latest('id')->firstOrFail(), $owner);
        $this->assertSame('Adopted, no run yet', $state()['label']);

        $run = $service->startRun($process, $owner, null, []);
        $first = $state();
        $this->assertSame('running', $first['state']);
        $this->assertSame(0, $first['done']);
        $this->assertGreaterThan(0, $first['total']);
        $this->assertStringStartsWith('Step 1: ', (string) $first['at']);

        foreach (ProcessRunStep::where('run_id', $run->id)->orderBy('position')->get() as $step) {
            $service->tick($step, $owner, null);
        }
        $last = $state();
        $this->assertSame('finished', $last['state']);
        $this->assertSame($last['total'], $last['done']);
    }

    public function test_removing_a_business_leaves_its_processes_alone(): void
    {
        $admin = $this->admin();
        $team = $this->business('Thandi Plumbing', 'running');
        $pilot = PilotBusiness::create(['team_id' => $team->id]);

        $this->actingAs($admin)->post(route('admin.growth.pilot.remove', $pilot))->assertRedirect(route('admin.growth', ['tab' => 'pilot']));
        $this->assertSame(0, PilotBusiness::count());
        $this->assertNotNull($team->fresh());
    }
}
