<?php

namespace Tests\Feature\Knowledge;

use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R-77: one official account; everything another account held moves onto it, which is verified, and the other is deleted. */
class ConsolidateOfficialAccountTest extends TestCase
{
    use RefreshDatabase;

    private function oldAccount(): User
    {
        $user = User::factory()->withPersonalTeam()->create(['email' => 'library@infodot.co.za', 'name' => 'InfoDot']);
        $user->forceFill(['current_team_id' => Team::where('user_id', $user->id)->value('id')])->save();

        return $user->fresh();
    }

    private function solutionOf(User $user, string $title = 'Old entry'): Solutions
    {
        $s = new Solutions;
        $s->user_id = $user->id;
        $s->team_id = $user->current_team_id;
        $s->visibility = Solutions::VISIBILITY_PUBLIC;
        $s->solution_title = $title;
        $s->solution_description = 'Body';
        $s->tags = 'tag';
        $s->duration = 1;
        $s->duration_type = 'hours';
        $s->steps = 1;
        $s->seed_key = 'old-'.$user->id;
        $s->save();

        $step = new Steps;
        $step->user_id = $user->id;
        $step->solution_id = $s->id;
        $step->solution_heading = 'Step';
        $step->solution_body = 'Do it';
        $step->save();

        return $s;
    }

    public function test_everything_moves_to_the_official_account_which_is_verified_and_the_old_one_is_deleted(): void
    {
        $old = $this->oldAccount();
        $oldTeamId = $old->current_team_id;
        $solution = $this->solutionOf($old);

        $this->artisan('knowledge:consolidate-account')->assertExitCode(0);

        $official = User::where('email', 'info@infodot.co.za')->firstOrFail();
        $this->assertNotNull($official->email_verified_at);
        $this->assertNull(User::where('email', 'library@infodot.co.za')->first());
        $this->assertNull(Team::find($oldTeamId));

        $moved = Solutions::withoutGlobalScopes()->findOrFail($solution->id);
        $this->assertSame($official->id, $moved->user_id);
        $this->assertSame($official->current_team_id, $moved->team_id);
        $this->assertSame($official->id, Steps::where('solution_id', $solution->id)->value('user_id'));
    }

    public function test_an_existing_unverified_official_account_gets_verified(): void
    {
        $official = User::factory()->withPersonalTeam()->unverified()->create(['email' => 'info@infodot.co.za']);
        $this->oldAccount();

        $this->artisan('knowledge:consolidate-account')->assertExitCode(0);

        $this->assertNotNull($official->fresh()->email_verified_at);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $old = $this->oldAccount();
        $solution = $this->solutionOf($old);

        $this->artisan('knowledge:consolidate-account', ['--dry' => true])->assertExitCode(0);

        $this->assertNotNull(User::find($old->id));
        $this->assertSame($old->id, Solutions::withoutGlobalScopes()->findOrFail($solution->id)->user_id);
        $this->assertNull(User::where('email', 'info@infodot.co.za')->first());
    }

    public function test_a_platform_administrator_is_never_deleted(): void
    {
        $old = $this->oldAccount();
        $old->forceFill(['is_platform_admin' => true])->save();

        $this->artisan('knowledge:consolidate-account')->assertExitCode(1);

        $this->assertNotNull(User::find($old->id));
    }

    public function test_the_official_account_cannot_be_folded_into_itself(): void
    {
        User::factory()->withPersonalTeam()->create(['email' => 'info@infodot.co.za']);

        $this->artisan('knowledge:consolidate-account', ['--from' => 'info@infodot.co.za'])->assertExitCode(1);
    }
}
