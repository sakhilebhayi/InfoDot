<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\CustomerTry;
use App\Models\Enquiry;
use App\Models\PlatformFeature;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Enquiries\SalesPipeline;
use App\Services\Journey\CustomerTries;
use App\Services\Processes\ProcessService;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Customer acquisition C3 (owner brief 2026-12-27): the plan for a way of finding customers, the sales it brought and what came of it. */
class CustomerTryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path(CustomerMethods::FILES))] as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->manager = User::factory()->withPersonalTeam()->create();
        $this->member = User::factory()->withPersonalTeam()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->team->users()->attach($this->manager, ['role' => 'manager']);
        $this->team->users()->attach($this->member, ['role' => 'member']);
        foreach ([$this->owner, $this->manager, $this->member] as $user) {
            $user->forceFill(['current_team_id' => $this->team->id])->save();
        }
        $this->turn('find_customers', PlatformFeature::AVAILABLE);
        $this->turn('sales_pipeline', PlatformFeature::AVAILABLE);
    }

    private function turn(string $key, string $state): void
    {
        PlatformFeature::where('platform_key', 'infodot')->where('key', $key)->sole()->update(['state' => $state]);
        $this->app->forgetScopedInstances();
    }

    private function process(string $slug = 'working-with-referral-partners'): BusinessProcess
    {
        $service = app(ProcessService::class);

        return $service->approve($service->createFromTemplate($this->team, $this->owner, ProcessTemplate::where('slug', $slug)->sole())->draft, $this->owner);
    }

    private function trying(string $slug = 'working-with-referral-partners', string $status = ProcessRun::OPEN): ProcessRun
    {
        $run = app(ProcessService::class)->startRun($this->process($slug), $this->owner, null, []);
        $run->forceFill(['status' => $status, 'completed_at' => $status === ProcessRun::DONE ? now() : null])->save();

        return $run->fresh();
    }

    /** @param  array<string, mixed>  $with */
    private function lead(User $by, array $with = []): Enquiry
    {
        $this->actingAs($by)->post(route('business.inbox.sales.store', $this->team), $with + ['name' => 'Thandi Walk-in', 'phone' => '082 000 0000', 'source' => 'call', 'subject' => 'A new geyser', 'category' => 'quote'])
            ->assertSessionHasNoErrors()->assertRedirect();

        return Enquiry::latest('id')->firstOrFail();
    }

    public function test_a_way_starts_with_a_plan_and_another_process_does_not_ask_for_one(): void
    {
        $process = $this->process();
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertOk()->assertSee('How many you will reach');
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['who' => ' Tilers in Mbombela ', 'target' => 10, 'until' => today()->addMonth()->toDateString(), 'budget' => 0])->assertSessionHasNoErrors();

        $try = CustomerTry::sole();
        $this->assertSame(['Tilers in Mbombela', 10, 0, 'working-with-referral-partners', null], [$try->who, $try->target, $try->budget, $try->slug, $try->reached]);
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $try->run]))->assertOk()->assertSee('What you are trying')->assertSee('For Tilers in Mbombela.')->assertSee('Spend nothing.');

        // A plan that cannot be right starts nothing.
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['until' => today()->subDay()->toDateString()])->assertSessionHasErrors('until');
        $this->assertSame(1, ProcessRun::count());

        $other = $this->process('monthly-stock-count');
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $other]))->assertOk()->assertDontSee('How many you will reach');
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $other]), ['who' => 'Nobody'])->assertSessionHasNoErrors();
        $this->assertSame(1, CustomerTry::count());
    }

    public function test_the_figures_keep_not_counted_apart_from_none_and_revenue_stays_with_the_owner(): void
    {
        $run = $this->trying(status: ProcessRun::DONE);
        $to = route('business.processes.run.try-figures', [$this->team, $run]);

        $this->actingAs($this->owner)->post($to, ['reached' => 12, 'answered' => '', 'customers' => 0, 'hours' => '6.5', 'spent' => 300, 'revenue' => 45000])->assertSessionHasNoErrors();
        $try = CustomerTry::sole();
        $this->assertSame([12, null, 0, 6.5, 300, 45000], [$try->reached, $try->answered, $try->customers, $try->hours, $try->spent, $try->revenue]);

        // A manager changes the counts, never sees the revenue and cannot change or empty it.
        $this->actingAs($this->manager)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('What it brought in')->assertSee('People you reached')->assertDontSee('45 000')->assertDontSee('those customers paid');
        $this->actingAs($this->manager)->post($to, ['reached' => 14, 'revenue' => 1])->assertSessionHasNoErrors();
        $this->assertSame([14, 45000, $this->manager->id], [$try->fresh()->reached, $try->fresh()->revenue, $try->fresh()->counted_by]);

        // A member reads and does not change; a stranger finds nothing.
        $this->actingAs($this->member)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertSee('People you reached')->assertDontSee('Save the figures')->assertDontSee('45 000');
        $this->actingAs($this->member)->post($to, ['reached' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create())->post($to, ['reached' => 1])->assertNotFound();
        $this->actingAs($this->owner)->post($to, ['reached' => -1])->assertSessionHasErrors('reached');
        $this->assertSame(14, $try->fresh()->reached);
    }

    public function test_the_plan_changes_only_while_the_run_is_open(): void
    {
        $open = $this->trying();
        $this->actingAs($this->owner)->post(route('business.processes.run.try-plan', [$this->team, $open]), ['who' => 'Builders'])->assertSessionHasNoErrors();
        $this->assertSame('Builders', CustomerTry::sole()->who);
        $this->actingAs($this->member)->post(route('business.processes.run.try-plan', [$this->team, $open]), ['who' => 'Me'])->assertForbidden();

        $done = $this->trying('networking-to-find-customers', ProcessRun::DONE);
        $this->actingAs($this->owner)->post(route('business.processes.run.try-plan', [$this->team, $done]), ['who' => 'Late'])->assertForbidden();
        $cancelled = $this->trying('visiting-businesses-to-sell', ProcessRun::CANCELLED);
        $this->actingAs($this->owner)->post(route('business.processes.run.try-figures', [$this->team, $cancelled]), ['reached' => 1])->assertForbidden();
    }

    public function test_a_possible_sale_says_what_brought_it_and_fills_the_figures(): void
    {
        $run = $this->trying();
        $this->actingAs($this->owner)->get(route('business.inbox.sales.add', $this->team))->assertOk()->assertSee('What brought them to you')->assertSee($run->process->name);
        $won = $this->lead($this->owner, ['way' => $run->id, 'value' => 9000]);
        $this->lead($this->owner, ['way' => $run->id, 'name' => 'Sipho Second']);
        $this->lead($this->owner, ['name' => 'Someone Else']);
        $this->actingAs($this->owner)->post(route('business.inbox.sale', [$this->team, $won]), ['stage' => 'won', 'value' => 9000, 'way' => $run->id])->assertSessionHasNoErrors();
        $this->assertSame($run->id, $won->fresh()->brought_by_run_id);

        $card = app(CustomerTries::class)->card($run->fresh(), $this->owner);
        $this->assertSame(['interested' => 2, 'customers' => 1, 'revenue' => 9000], $card['fromSales']);
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertSee('Your sales list has 2 people from this, 1 won.')->assertDontSee('Thandi');
        // The sales list is the owner's: a manager is not told what is in it.
        $this->assertNull(app(CustomerTries::class)->card($run->fresh(), $this->manager)['fromSales']);

        // Removing the person's details leaves the count.
        app(SalesPipeline::class)->clear($won->fresh());
        $this->assertSame(1, app(CustomerTries::class)->card($run->fresh(), $this->owner)['fromSales']['customers']);

        // Taken out of the list, it no longer counts.
        $second = Enquiry::where('brought_by_run_id', $run->id)->whereNull('lead_cleared_at')->sole();
        app(SalesPipeline::class)->set($second, $this->owner, null, null, null, null, $run->id);
        $this->assertNull($second->fresh()->brought_by_run_id);
    }

    public function test_only_a_way_the_person_may_see_can_be_chosen_and_a_form_without_it_changes_nothing(): void
    {
        $run = $this->trying();
        $lead = $this->lead($this->owner, ['way' => $run->id]);
        $this->actingAs($this->owner)->post(route('business.inbox.sale', [$this->team, $lead]), ['stage' => 'contacted'])->assertSessionHasNoErrors();
        $this->assertSame($run->id, $lead->fresh()->brought_by_run_id);
        $this->actingAs($this->owner)->post(route('business.inbox.sale', [$this->team, $lead]), ['stage' => 'contacted', 'way' => ''])->assertSessionHasNoErrors();
        $this->assertNull($lead->fresh()->brought_by_run_id);

        $stock = $this->trying('monthly-stock-count');
        $this->actingAs($this->owner)->post(route('business.inbox.sale', [$this->team, $lead]), ['stage' => 'contacted', 'way' => $stock->id])->assertSessionHasErrors('way');

        // Finished long ago: no longer offered, kept where it was said.
        $lead->refresh()->forceFill(['brought_by_run_id' => $run->id])->save();
        $run->forceFill(['status' => ProcessRun::DONE, 'completed_at' => now()->subDays(120)])->save();
        $this->assertTrue(app(CustomerTries::class)->choices($this->team, $this->owner)->isEmpty());
        $this->actingAs($this->owner)->get(route('business.inbox.show', [$this->team, $lead]))->assertOk()->assertDontSee('What brought them to you');
        $this->actingAs($this->owner)->post(route('business.inbox.sale', [$this->team, $lead]), ['stage' => 'quoted'])->assertSessionHasNoErrors();
        $this->assertSame($run->id, $lead->fresh()->brought_by_run_id);
    }

    public function test_the_page_lists_what_the_business_is_trying(): void
    {
        $this->actingAs($this->owner)->get(route('find-customers'))->assertOk()->assertDontSee('You are trying');
        $run = $this->trying();
        $this->actingAs($this->owner)->get(route('find-customers'))->assertSee('You are trying')->assertSee(route('business.processes.run', [$this->team, $run]));
        $this->actingAs(User::factory()->create())->get(route('find-customers'))->assertDontSee('You are trying');
    }

    public function test_switched_off_nothing_is_asked_shown_or_kept(): void
    {
        $run = $this->trying();
        $this->turn('find_customers', 'development');

        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $run->process]))->assertOk()->assertDontSee('How many you will reach');
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('What you are trying');
        $this->actingAs($this->owner)->get(route('business.inbox.sales.add', $this->team))->assertOk()->assertDontSee('What brought them to you');
        $this->actingAs($this->owner)->post(route('business.processes.run.try-plan', [$this->team, $run]), ['who' => 'x'])->assertNotFound();
        $this->actingAs($this->owner)->post(route('business.processes.run.try-figures', [$this->team, $run]), ['reached' => 1])->assertNotFound();
        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $run->process]), ['who' => 'x'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('customer_tries', 0);
    }
}
