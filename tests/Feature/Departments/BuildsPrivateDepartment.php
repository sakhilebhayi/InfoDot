<?php

namespace Tests\Feature\Departments;

use App\Models\BusinessDepartment;
use App\Models\BusinessGoal;
use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentService;
use App\Services\Journey\BusinessGoals;
use App\Services\Processes\ProcessService;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Support\Facades\DB;

/** A business whose People department holds a process, two runs, a draft and a goal, each carrying the word "Zebra" so a leak is readable. */
trait BuildsPrivateDepartment
{
    protected User $owner;

    protected User $admin;

    /** In the People department, an ordinary member of the business. */
    protected User $insider;

    protected User $manager;

    protected User $member;

    /** Outside the department, with one step in the first run. */
    protected User $helper;

    protected Team $team;

    protected BusinessDepartment $department;

    protected BusinessProcess $process;

    protected ProcessRun $run;

    protected ProcessRun $otherRun;

    protected BusinessGoal $goal;

    protected function buildPrivateDepartment(bool $private = true): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'available']);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Northwind']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

        foreach (['admin' => 'admin', 'manager' => 'manager', 'member' => 'member', 'insider' => 'member', 'helper' => 'member'] as $who => $role) {
            $this->{$who} = User::factory()->create(['current_team_id' => $this->team->id]);
            $this->team->users()->attach($this->{$who}, ['role' => $role]);
        }

        $departments = app(DepartmentService::class);
        $this->department = $departments->save($this->team, 'people', ['private' => $private]);
        $departments->addPerson($this->department, $this->insider, head: true);

        $service = app(ProcessService::class);
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $template = ProcessTemplate::where('slug', 'handling-a-disciplinary-matter-fairly')->firstOrFail();
        // On the level the business is on, so its journey desk would show it.
        $template->update(['journey_level' => 1]);
        $process = $service->createFromTemplate($this->team, $this->owner, $template);
        $draft = $process->draft;
        $draft->forceFill(['name' => 'Zebra hearing', 'purpose' => 'Zebra purpose', 'steps' => [
            ['title' => 'Zebra first step', 'instructions' => 'Zebra instructions', 'role' => 'member', 'due_days' => 1, 'approval' => false],
            ['title' => 'Zebra second step', 'instructions' => null, 'role' => 'member', 'due_days' => 2, 'approval' => false],
        ]])->save();
        $process->update(['name' => 'Zebra hearing', 'next_review_on' => today()->subDay()]);
        $service->approve($draft->fresh(), $this->owner);
        $process->refresh()->update(['next_review_on' => today()->subDay()]);

        $this->run = $service->startRun($process->fresh(), $this->owner, 'Zebra helped run', [$this->helper->id]);
        $this->otherRun = $service->startRun($process->fresh(), $this->owner, 'Zebra secret run', []);
        $this->run->steps()->update(['due_on' => today()->subDay()]);
        $this->otherRun->steps()->update(['due_on' => today()->subDay()]);
        $service->startVersion($process->fresh(), $this->owner);
        $this->process = $process->fresh();

        $this->goal = app(BusinessGoals::class)->create($this->team, $this->owner, [
            'title' => 'Zebra goal', 'starter' => null, 'unit' => 'cases', 'start_value' => 9, 'target_value' => 1, 'due_on' => today()->addMonth()->toDateString(),
            'owner_id' => $this->owner->id, 'templates' => [$template->id],
        ]);
        app(BusinessGoals::class)->record($this->goal, $this->owner, 5, today()->toDateString(), 'Zebra note');
        $departments->placeGoal($this->goal, 'people');
    }
}
