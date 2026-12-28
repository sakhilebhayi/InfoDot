<?php

namespace Tests\Feature\Departments;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Models\WorkChoice;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\WorkList;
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

    public function test_what_was_set_aside_for_everyone_comes_back_only_to_those_who_may_read_the_goal(): void
    {
        $this->buildPrivateDepartment();
        $list = app(WorkList::class);
        $line = $list->for($this->team, $this->manager)['lines']->last(fn (array $l): bool => $l['kind'] === 'journey');
        $this->actingAs($this->owner)->post(route('business.work.choose', $this->team), ['item' => $line['key'], 'choice' => WorkChoice::LATER, 'until' => today()->addMonth()->toDateString()])->assertSessionHasNoErrors();
        $this->goal->templates()->syncWithoutDetaching([$line['template']->id]);

        $this->assertStringContainsString('you have a goal it helps with', $list->for($this->team->refresh(), $this->owner)['lines']->firstWhere('key', $line['key'])['back'] ?? '');
        $theirs = $list->for($this->team, $this->manager);
        $this->assertStringNotContainsString('goal', (string) json_encode([$theirs['lines']->firstWhere('key', $line['key'])['back'] ?? null, $theirs['lines']->firstWhere('key', $line['key'])['why'] ?? null]));
    }

    /** @return list<string> */
    private function toward(User $reader): array
    {
        return app(JourneyDesk::class)->for($this->team, $reader)['toward']->map(fn (array $i): string => $i['template']->slug)->all();
    }
}
