<?php

namespace Tests\Feature\Departments;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Guided onboarding G7: the goal of a private department neither reorders anything for others nor is named to them. */
class PrivateGoalOrderTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    public function test_only_people_who_may_read_a_goal_have_their_list_moved_by_it(): void
    {
        $this->buildPrivateDepartment();
        $slug = 'planning-succession-for-key-people';
        $this->goal->templates()->attach(ProcessTemplate::where('slug', $slug)->value('id'));

        $this->assertContains($slug, $this->toward($this->owner));
        $this->assertNotContains($slug, $this->toward($this->manager));
        $this->actingAs($this->manager)->get('/home')->assertOk()->assertDontSee('Zebra');
    }

    /** @return list<string> */
    private function toward(User $reader): array
    {
        return app(JourneyDesk::class)->for($this->team, $reader)['toward']->map(fn (array $i): string => $i['template']->slug)->all();
    }
}
