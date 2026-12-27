<?php

namespace Tests\Feature\Joined;

use App\Models\BusinessProcess;
use App\Models\Enquiry;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentService;
use App\Services\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Business Operating System R6: a process started from a customer's enquiry. The people following the run learn that an enquiry started it and
 * nothing about the customer; the enquiry names a process only to someone who may see it.
 */
class EnquiryProcessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private User $customer;

    private Team $team;

    private Enquiry $enquiry;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->owner = User::factory()->create(['name' => 'Olive Owner']);
        $this->manager = User::factory()->create(['name' => 'Mpho Manager']);
        $this->member = User::factory()->create(['name' => 'Lindi Member']);
        $this->customer = User::factory()->withPersonalTeam()->create(['name' => 'Zanele Zebra']);
        $this->team = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Boreholes', 'personal_team' => false]);
        $this->team->profileOrNew()->forceFill(['visibility' => 'public', 'description' => 'We drill boreholes.'])->save();
        $this->team->users()->attach($this->manager, ['role' => 'manager']);
        $this->team->users()->attach($this->member, ['role' => 'member']);
        $this->switch('available');
        $this->actingAs($this->customer)->post('/business/'.$this->team->uuid.'/message', [
            'subject' => 'Zebra farm borehole', 'category' => 'quote', 'body' => 'We need a borehole drilled on Zebra farm near Hazyview. When could you come?',
        ])->assertRedirect();
        $this->enquiry = Enquiry::firstOrFail();
    }

    private function switch(string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'joined_departments')->update(['state' => $state]);
        $this->app->forgetScopedInstances();
    }

    private function process(string $name = 'Writing a quote', ?string $department = null): BusinessProcess
    {
        $service = app(ProcessService::class);
        $process = $service->create($this->team, $this->owner, ['name' => $name, 'steps' => [
            ['title' => 'Visit the site', 'role' => 'member', 'approval' => false], ['title' => 'Send the quote', 'role' => 'member', 'approval' => false],
        ]]);
        $service->approve($process->draft, $this->owner);
        $process->forceFill(['department' => $department])->save();

        return $process->fresh();
    }

    private function start(User $as, BusinessProcess $process): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($as->fresh())->post(route('business.inbox.process', [$this->team, $this->enquiry]), ['process' => $process->id]);
    }

    private function open(User $as): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($as->fresh())->get(route('business.inbox.show', [$this->team, $this->enquiry]));
    }

    public function test_the_owner_starts_a_process_and_both_pages_lead_to_each_other(): void
    {
        $process = $this->process();
        $this->open($this->owner)->assertOk()->assertSee('Work from this enquiry')->assertSee('Writing a quote');

        $response = $this->start($this->owner, $process);
        $run = ProcessRun::firstOrFail();
        $response->assertRedirect(route('business.processes.run', [$this->team, $run]));
        $this->assertSame('Enquiry of '.$this->enquiry->created_at->format('j M Y'), $run->label);

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('Started from a customer enquiry.')->assertSee(route('business.inbox.show', [$this->team, $this->enquiry]), false)->assertDontSee('in Dot.Forms');
        $this->open($this->owner)->assertSee(route('business.processes.run', [$this->team, $run]), false)->assertSee('0 of 2 steps done')->assertSee('Started a process from this enquiry');
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertOk()->assertSee('started a run from a customer enquiry');
    }

    public function test_someone_following_the_run_learns_nothing_about_the_customer(): void
    {
        $this->start($this->owner, $this->process())->assertRedirect();
        $run = ProcessRun::firstOrFail();

        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('Started from a customer enquiry.')->assertDontSee('Zebra')->assertDontSee($this->enquiry->uuid);
        $this->assertStringNotContainsString('Zebra', (string) json_encode([$run->toArray(), DB::table('business_process_events')->get()]));
    }

    public function test_asking_twice_opens_the_same_run_and_a_cancelled_one_can_be_started_again(): void
    {
        $process = $this->process();
        $this->start($this->owner, $process);
        $this->start($this->owner, $process)->assertSessionHas('status', 'This process was already started from the enquiry. This is that run.');
        $this->assertSame(1, ProcessRun::count());

        app(ProcessService::class)->cancelRun(ProcessRun::firstOrFail(), $this->owner);
        $this->start($this->owner, $process)->assertRedirect();
        $this->assertSame(2, ProcessRun::count());
    }

    public function test_it_takes_both_permissions(): void
    {
        $process = $this->process();
        // A manager runs processes, but does not handle this enquiry until it is given to them.
        $this->start($this->manager, $process)->assertNotFound();
        $this->enquiry->forceFill(['assigned_to' => $this->manager->id])->save();
        $this->start($this->manager, $process)->assertRedirect();

        // A member handles the enquiry, but does not start processes.
        $this->enquiry->forceFill(['assigned_to' => $this->member->id])->save();
        $this->start($this->member, $this->process('Second process'))->assertForbidden();
        $this->open($this->member)->assertOk()->assertDontSee('Start a process')->assertDontSee('Second process');

        $this->start($this->customer, $process)->assertNotFound();
        $this->assertSame(1, ProcessRun::count());
    }

    public function test_a_private_department_stays_private_on_the_enquiry(): void
    {
        $hidden = $this->process('Hidden process', 'sales');
        app(DepartmentService::class)->save($this->team, 'sales', ['private' => true]);
        $this->start($this->owner, $hidden)->assertRedirect();
        $run = ProcessRun::firstOrFail();

        $this->enquiry->forceFill(['assigned_to' => $this->manager->id])->save();
        $this->open($this->manager)->assertOk()->assertDontSee('Hidden process')->assertDontSee($run->uuid);
        $this->start($this->manager, $hidden)->assertSessionHasErrors(['process' => 'That process cannot be started from this enquiry. Choose another one.']);
        $this->open($this->owner)->assertSee('Hidden process');
    }

    public function test_another_business_s_process_a_draft_and_a_closed_enquiry_are_refused(): void
    {
        $process = $this->process();
        $other = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Other', 'personal_team' => false]);
        $process->forceFill(['team_id' => $other->id])->save();
        $this->start($this->owner, $process)->assertSessionHasErrors('process');

        $draft = app(ProcessService::class)->create($this->team, $this->owner, ['name' => 'Draft', 'steps' => [['title' => 'One', 'role' => null, 'approval' => false]]]);
        $this->start($this->owner, $draft)->assertSessionHasErrors('process');

        $process->forceFill(['team_id' => $this->team->id])->save();
        $this->enquiry->forceFill(['status' => Enquiry::CLOSED])->save();
        $this->start($this->owner, $process)->assertSessionHasErrors('process');
        $this->assertSame(0, ProcessRun::count());
    }

    public function test_the_customer_never_sees_the_work(): void
    {
        $this->start($this->owner, $this->process());
        $this->actingAs($this->customer)->get(route('inbox.show', $this->enquiry))->assertOk()->assertDontSee('Writing a quote')->assertDontSee('Started a process');
    }

    public function test_switched_off_the_enquiry_page_is_as_it_was(): void
    {
        $process = $this->process();
        $this->switch('development');
        $this->open($this->owner)->assertOk()->assertDontSee('Work from this enquiry');
        $this->start($this->owner, $process)->assertNotFound();
    }
}
