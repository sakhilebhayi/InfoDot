<?php

namespace Tests\Feature\Processes;

use App\Models\JourneyAnswer;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkChoice;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\JourneyMailer;
use App\Services\Journey\WorkChoices;
use App\Services\Journey\WorkList;
use App\Services\Journey\WorkListFeature;
use App\Services\Knowledge\LinkRecord;
use App\Services\Processes\ProcessService;
use App\Services\Workspace\WorkspaceFeature;
use App\Support\Processes\Rhythm;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Business navigation N4: one list of work, in one order, each thing once, with choices that hold until a fact behind the line changes. */
class WorkListTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        // What each page says before the switches of guided onboarding; what it says with all of them on is in GuidedOnboardingOpenTest.
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_fit', 'continue', 'the_week', 'usual_week'])->update(['state' => 'development']);
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        [$this->owner, $this->team] = $this->business();
        $this->manager = $this->join('manager');
        $this->member = $this->join('member');
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        app(LinkRecord::class)->rebuild();
        $this->turn('available');
        // The list on the office page. The homepage by stage shows the same list its own way (HomeStageTest).
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'home_stages')->update(['state' => 'development']);
    }

    /** @return array{User, Team} */
    private function business(): array
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return [$owner, $team];
    }

    private function join(string $role): User
    {
        $user = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($user, ['role' => $role]);

        return $user;
    }

    private function turn(string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'business_workspace', 'workspace', 'work_list'])->update(['state' => $state]);
        foreach ([JourneyDeskFeature::class, WorkspaceFeature::class, WorkListFeature::class] as $feature) {
            app()->forgetInstance($feature);
        }
    }

    private function runOf(string $slug, ?User $for = null): ProcessRun
    {
        $service = app(ProcessService::class);
        $process = $service->approve($service->createFromTemplate($this->team, $this->owner, ProcessTemplate::where('slug', $slug)->firstOrFail())->draft, $this->owner);

        return $service->startRun($process, $this->owner, null, $for === null ? [] : array_fill(0, count($process->currentVersion->stepsForLevel()), $for->id));
    }

    /** @return Collection<int, array<string, mixed>> */
    private function lines(User $user, ?Team $team = null, string $which = 'lines'): Collection
    {
        return app(WorkList::class)->for($team ?? $this->team, $user->fresh())[$which];
    }

    /** @param array<string, mixed> $data */
    private function choose(User $user, string $item, string $choice, array $data = []): TestResponse
    {
        return $this->actingAs($user->fresh())->from(route('dashboard'))->post(route('business.work.choose', $this->team), ['item' => $item, 'choice' => $choice, ...$data]);
    }

    private function firstProcess(User $user): string
    {
        return $this->lines($user)->firstWhere('kind', 'journey')['key'];
    }

    public function test_the_list_is_registered_switched_off_and_the_page_is_as_before(): void
    {
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2027_01_15_100000_create_work_choices.php'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/migrations/2027_01_15_100000_create_work_choices.php'])->assertSuccessful();
        $this->assertSame('development', DB::table('platform_features')->where('key', 'work_list')->value('state'));
        app()->forgetInstance(WorkListFeature::class);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('Your next steps')->assertDontSee('data-work>', false);
        $this->choose($this->owner, 'profile', 'first')->assertNotFound();
    }

    public function test_the_list_is_switched_on_and_an_administrators_choice_is_left_alone(): void
    {
        // Owner, 2026-12-27: the list is open to everyone signed in, with its Privacy Policy section.
        $open = require database_path('migrations/2027_01_16_100000_open_the_work_list.php');
        $state = fn (?string $to = null) => tap(DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'work_list'), fn ($q) => $to && $q->update(['state' => $to]))->value('state');

        $state('development');
        $open->up();
        $this->assertSame('available', $state());

        $state('paused');
        $open->up();
        $this->assertSame('paused', $state());

        $this->get(route('policy'))->assertOk()->assertSee('Your list of next steps')->assertSee('We remove choices after 12 months without a change')->assertSee('stays there until someone changes it');
    }

    public function test_one_order_each_thing_once_with_the_reason(): void
    {
        $run = $this->runOf('registering-the-business', $this->owner);
        $steps = $run->steps()->orderBy('position')->get();
        app(ProcessService::class)->tick($steps[0], $this->owner, null);
        $steps[2]->update(['due_on' => today()->subDays(2)]);
        $draft = app(ProcessService::class)->createFromTemplate($this->team, $this->manager, ProcessTemplate::where('slug', 'monthly-stock-count')->firstOrFail());
        app(ProcessService::class)->submit($draft->draft, $this->manager);

        $lines = $this->lines($this->owner);
        $this->assertSame(['draft:'.$draft->draft->id, 'step:'.$steps[2]->id, 'step:'.$steps[1]->id], $lines->take(3)->pluck('key')->all());
        $this->assertStringContainsString('Overdue since', $lines[1]['why']);
        $this->assertStringContainsString('You stopped here on '.today()->format('j M').': you finished “'.$steps[0]->title.'”', $lines[2]['why']);
        $this->assertSame($lines->pluck('key')->unique()->count(), $lines->count(), 'nothing twice');
        $this->assertSame($lines->pluck('url')->unique()->count(), $lines->count());
        $this->assertSame($lines->pluck('group')->sort()->values()->all(), $lines->pluck('group')->all());
        $this->assertTrue($lines->every(fn ($l) => trim($l['why']) !== ''));
    }

    public function test_a_process_just_started_is_where_the_person_stopped_but_not_for_anybody_else(): void
    {
        $step = $this->runOf('registering-the-business')->steps()->orderBy('position')->first();
        $line = $this->lines($this->owner)->first();
        $this->assertSame('step:'.$step->id, $line['key']);
        $this->assertStringContainsString('you started this process', $line['why']);
        // An approval is read before it is given, so only a step without one can be marked done from here.
        $this->assertNull($line['step']);
        $step->update(['needs_approval' => false]);
        $this->assertTrue($this->lines($this->owner)->first()['step']->is($step));
        $this->assertFalse($this->lines($this->manager)->contains('kind', 'stopped'));
        $this->assertCount(0, $this->lines($this->member));
    }

    public function test_what_follows_a_finished_run_comes_before_the_rest_of_the_journey(): void
    {
        $run = $this->runOf('registering-the-business');
        foreach ($run->steps()->orderBy('position')->get() as $step) {
            app(ProcessService::class)->tick($step, $this->owner, null);
        }

        $line = $this->lines($this->owner)->first();
        $this->assertSame('follows', $line['kind']);
        $this->assertStringStartsWith('You finished '.$run->process->name.'. ', $line['why']);

        // Somebody who cannot start a process is not handed one, and is told plainly that nothing is needed.
        $this->assertCount(0, $this->lines($this->member));
        $this->actingAs($this->member)->get(route('dashboard'))->assertOk()->assertSee('Nothing needs you right now.');
    }

    public function test_three_lines_show_and_the_rest_open_on_request(): void
    {
        $page = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('data-work>', false);
        $more = $this->lines($this->owner)->count() - WorkList::SHOWN;
        $this->assertGreaterThan(0, $more);
        $page->assertSee("Show $more more")->assertDontSee('data-journey-next', false);
        $this->assertSame($more + WorkList::SHOWN, substr_count($page->getContent(), 'data-work-line='));
    }

    public function test_later_hides_a_line_until_its_day_and_says_so(): void
    {
        $key = $this->firstProcess($this->owner);
        $day = today()->addDays(5);
        $this->choose($this->owner, $key, 'later', ['until' => $day->toDateString()])->assertSessionHas('status', 'Moved to '.$day->format('j F').'.');
        $this->assertNull($this->lines($this->owner)->firstWhere('key', $key));
        $this->assertSame([$key], $this->lines($this->owner, which: 'aside')->pluck('key')->all());
        $this->assertNotNull($this->lines($this->manager)->firstWhere('key', $key), 'a day is one person\'s choice');

        $this->travelTo($day->copy()->addHours(8));
        $this->assertSame('You moved this to '.$day->format('j M').'.', $this->lines($this->owner)->firstWhere('key', $key)['back']);

        foreach (['', today()->toDateString(), today()->addYears(2)->toDateString()] as $bad) {
            $this->choose($this->owner, $key, 'later', ['until' => $bad])->assertSessionHasErrors('until');
        }
    }

    public function test_a_step_set_aside_returns_only_when_a_fact_changes_and_says_which(): void
    {
        $step = $this->runOf('registering-the-business')->steps()->where('needs_approval', false)->orderBy('position')->first();
        $step->update(['assignee_id' => $this->member->id]);
        $key = 'step:'.$step->id;
        $this->choose($this->member, $key, 'not_for_us')->assertSessionHasErrors('reason');
        $this->choose($this->member, $key, 'not_for_us', ['reason' => 'The accountant does it'])->assertSessionHas('status', 'Set aside for you. Other people still see it.');

        $this->travel(3)->days();
        $this->assertNull($this->lines($this->member)->firstWhere('key', $key), 'time alone changes nothing');

        $step->update(['due_on' => today()->addDays(12)]);
        $this->assertSame('Back because its date changed.', $this->lines($this->member)->firstWhere('key', $key)['back']);

        // Set aside again with the date known, it stays away while the date does; taking the date off asks nothing new.
        $this->choose($this->member, $key, 'not_for_us', ['reason' => 'Still the accountant']);
        $this->assertNull($this->lines($this->member)->firstWhere('key', $key));
        $step->update(['due_on' => null]);
        $this->assertNull($this->lines($this->member)->firstWhere('key', $key));
        $step->update(['hold' => ProcessRunStep::BLOCKED, 'hold_reason' => 'No card', 'held_at' => now()]);
        $this->assertSame('Back because it is now waiting or blocked.', $this->lines($this->member)->firstWhere('key', $key)['back']);
    }

    public function test_not_for_us_by_the_owner_holds_for_everyone_and_by_a_manager_only_for_them(): void
    {
        $key = $this->firstProcess($this->manager);
        $this->choose($this->manager, $key, 'not_for_us', ['reason' => 'Not my work']);
        $this->assertNull($this->lines($this->manager)->firstWhere('key', $key));
        $this->assertNotNull($this->lines($this->owner)->firstWhere('key', $key));
        $this->assertSame(0, JourneyAnswer::count());

        $key = $this->lines($this->owner)->where('kind', 'journey')->last()['key'];
        $this->choose($this->owner, $key, 'not_for_us', ['reason' => 'We rent no premises'])->assertSessionHas('status');
        $this->assertDatabaseHas('journey_answers', ['team_id' => $this->team->id, 'answer' => JourneyAnswer::NOT_FOR_US, 'reason' => 'We rent no premises']);
        $this->assertNull($this->lines($this->owner)->firstWhere('key', $key));
        $this->assertNull($this->lines($this->manager)->firstWhere('key', $key));
    }

    public function test_the_company_page_set_aside_by_the_owner_can_be_brought_back(): void
    {
        $this->choose($this->owner, 'profile', 'not_for_us', ['reason' => 'We sell to one customer'])->assertSessionHas('status', 'Set aside for the whole business.');
        $row = WorkChoice::sole();
        $this->assertTrue($row->isForTeam());
        $this->assertNull($this->lines($this->owner)->firstWhere('key', 'profile'));
        $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertSee('Set aside: 1')->assertSee('We sell to one customer');

        $back = route('business.work.back', [$this->team, $row->id]);
        $this->actingAs($this->manager->fresh())->post($back)->assertForbidden();
        $this->actingAs($this->owner->fresh())->post($back)->assertSessionHas('status', 'Back on the list.');
        $this->assertNotNull($this->lines($this->owner)->firstWhere('key', 'profile'));
    }

    public function test_put_first_and_already_in_place(): void
    {
        $key = $this->lines($this->owner)->last()['key'];
        $this->choose($this->owner, $key, 'first');
        $this->assertSame($key, $this->lines($this->owner)->first()['key']);
        $this->assertNotSame($key, $this->lines($this->manager)->first()['key']);
        $this->actingAs($this->owner->fresh())->post(route('business.work.back', [$this->team, WorkChoice::sole()->id]));
        $this->assertNotSame($key, $this->lines($this->owner)->first()['key']);

        $key = $this->firstProcess($this->owner);
        $this->choose($this->manager, $key, 'in_place')->assertForbidden();
        $this->choose($this->owner, $key, 'in_place')->assertSessionHas('status', 'Marked as in place for your business.');
        $this->assertDatabaseHas('journey_answers', ['team_id' => $this->team->id, 'answer' => JourneyAnswer::IN_PLACE]);
        $this->assertNull($this->lines($this->manager)->firstWhere('key', $key));
    }

    public function test_a_decision_somebody_waits_for_can_wait_but_never_be_refused(): void
    {
        $draft = app(ProcessService::class)->createFromTemplate($this->team, $this->manager, ProcessTemplate::where('slug', 'monthly-stock-count')->firstOrFail());
        app(ProcessService::class)->submit($draft->draft, $this->manager);
        $key = 'draft:'.$draft->draft->id;
        $this->choose($this->owner, $key, 'not_for_us', ['reason' => 'No'])->assertForbidden();
        $this->choose($this->owner, $key, 'later', ['until' => Rhythm::today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->assertNull($this->lines($this->owner)->firstWhere('key', $key));
        $this->choose($this->member, $key, 'later', ['until' => Rhythm::today()->addDay()->toDateString()])->assertSessionHas('status', 'That line is no longer on your list.');
    }

    public function test_one_business_never_sees_or_changes_the_choices_of_another(): void
    {
        [$other, $theirs] = $this->business();
        $key = $this->firstProcess($this->owner);
        $this->choose($this->owner, $key, 'later', ['until' => today()->addDays(5)->toDateString()]);
        $this->choose($this->owner, 'profile', 'not_for_us', ['reason' => 'Private reason']);

        $this->assertNotNull($this->lines($other, $theirs)->firstWhere('key', $key));
        $this->assertCount(0, $this->lines($other, $theirs, 'aside'));
        $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertDontSee('Private reason');

        $this->choose($other, $key, 'first')->assertNotFound();
        foreach (WorkChoice::pluck('id') as $id) {
            $this->actingAs($other->fresh())->post(route('business.work.back', [$this->team, $id]))->assertNotFound();
            $this->actingAs($other->fresh())->post(route('business.work.back', [$theirs, $id]))->assertNotFound();
        }
        // The same person in two businesses keeps them apart, and one person's choice is not another's to undo.
        $theirs->users()->attach($this->owner, ['role' => 'admin']);
        $this->assertNotNull($this->lines($this->owner, $theirs)->firstWhere('key', $key));
        $mine = WorkChoice::where('choice', 'later')->sole();
        $this->actingAs($this->manager->fresh())->post(route('business.work.back', [$this->team, $mine->id]))->assertNotFound();
        $this->assertSame(2, WorkChoice::count());
    }

    public function test_a_choice_is_forgotten_after_twelve_months_and_goes_with_the_account(): void
    {
        $key = $this->firstProcess($this->manager);
        $this->choose($this->manager, $key, 'not_for_us', ['reason' => 'Not my work']);
        $this->choose($this->owner, 'profile', 'not_for_us', ['reason' => 'One customer']);
        $this->travel(WorkChoice::KEEP_MONTHS)->months();
        $this->travel(1)->days();
        $this->assertNotNull($this->lines($this->manager)->firstWhere('key', $key));
        $this->assertSame(2, app(WorkChoices::class)->forgetOld());

        $this->choose($this->manager, $key, 'first');
        $this->manager->forceDelete();
        $this->assertSame(0, WorkChoice::count());
    }

    public function test_the_kind_of_business_decides_the_order_when_the_desk_says_so(): void
    {
        $desk = app(JourneyDesk::class)->for($this->team, $this->owner);
        $todo = collect($desk['items'])->where('state', 'todo')->values();
        $desk['items'] = $todo->map(fn ($i, $n) => [...$i, 'fit' => ['label' => ['optional', 'should', 'must', 'left_out'][$n] ?? 'should', 'reason' => 'You employ people']])->all();
        $lines = app(WorkList::class)->for($this->team, $this->owner, $desk)['lines']->where('kind', 'journey')->values();
        $this->assertSame('process:'.$todo[2]['template']->slug, $lines[0]['key']);
        $this->assertSame('Must do. You employ people.', $lines[0]['why']);
        $this->assertSame('Good practice. You employ people.', $lines[1]['why']);
        $this->assertNotContains('process:'.$todo[0]['template']->slug, $lines->pluck('key'));
        $this->assertNotContains('process:'.$todo[3]['template']->slug, $lines->pluck('key'));
    }

    private function continues(): void
    {
        DB::table('platform_features')->where('key', 'continue')->update(['state' => 'available']);
    }

    public function test_the_desk_opens_on_where_the_person_stopped_and_shows_it_once(): void
    {
        $run = $this->runOf('testing-a-business-idea', $this->owner);
        $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->assertDontSee('Continue where you stopped');
        $this->continues();
        app(ProcessService::class)->tick($step = $run->steps()->orderBy('position')->first(), $this->owner, null);
        $next = $run->steps()->whereNull('done_at')->orderBy('position')->first();

        $page = $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->assertSee('Continue where you stopped')->assertSee('you finished “'.$step->title.'”');
        $this->assertSame(1, substr_count((string) $page->getContent(), 'data-work-line="step:'.$next->id.'"'));

        // Late, it is still where they stopped, and the greeting no longer says that nothing needs them.
        $next->update(['due_on' => today()->subDays(2)]);
        $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->assertSee('Continue where you stopped')->assertSee('Overdue since')
            ->assertSee('you finished “'.$step->title.'”')->assertSee('late or waiting for you')->assertDontSee('Nothing needs you right now.');

        // Moved to a later date, it is not put in front of the person any more.
        $this->choose($this->owner, 'step:'.$next->id, 'later', ['until' => today()->addWeek()->toDateString()])->assertRedirect();
        $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->assertDontSee('data-work-line="step:'.$next->id.'"', false);
    }

    public function test_the_quiet_week_email_and_the_progress_page_follow_the_list(): void
    {
        $listed = fn (): ?array => (new \ReflectionMethod(JourneyMailer::class, 'listed'))->invoke(app(JourneyMailer::class), $this->owner->fresh());
        $this->assertNull($listed());
        $this->continues();
        $first = $this->firstProcess($this->owner);
        $this->assertSame('desk_start_'.substr($first, 8), $listed()['next']['stage']);

        $this->choose($this->owner, $first, 'later', ['until' => today()->addWeek()->toDateString()]);
        $second = $this->firstProcess($this->owner);
        $this->assertNotSame($first, $second);
        $this->assertSame('desk_start_'.substr($second, 8), $listed()['next']['stage']);
        $this->actingAs($this->owner->fresh())->get(route('business.journey.progress', $this->team))->assertOk()
            ->assertSeeInOrder(['data-progress-focus', ProcessTemplate::where('slug', substr($second, 8))->value('title')], false);

        // Everything moved or set aside is a decision: the email has nothing to add. With the list off it is as before.
        $user = $this->owner->fresh();
        foreach (range(1, 4) as $round) {
            foreach ($this->lines($user) as $line) {
                app(WorkChoices::class)->choose($this->team, $user, $line, WorkChoice::LATER, today()->addMonth(), null);
            }
        }
        $this->assertSame([], $listed());
        $this->turn('development');
        $this->assertNull($listed());
    }
}
