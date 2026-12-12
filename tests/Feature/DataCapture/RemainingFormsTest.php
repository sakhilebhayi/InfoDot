<?php

namespace Tests\Feature\DataCapture;

use App\Livewire\PlatformLink;
use App\Livewire\Search;
use App\Livewire\SolutionConfirmations;
use App\Models\PlatformFeature;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The remaining forms of the data capture brief: searches that cannot carry a document, fields the server needs marked
 * on the page, and Livewire values a browser must not change.
 */
class RemainingFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_very_long_search_is_cut_rather_than_searched_whole(): void
    {
        $long = str_repeat('pricing ', 500);

        $this->get('/help?q='.urlencode($long))->assertOk()->assertDontSee($long, false);
        $this->get('/solution-results?search='.urlencode($long))->assertOk();
        $this->assertSame(200, mb_strlen(Livewire::actingAs(User::factory()->create())->test(Search::class)->set('query', $long)->get('query')));
    }

    public function test_fields_the_server_needs_are_marked_required_on_the_page(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = Team::forceCreate(['user_id' => $owner->id, 'name' => 'Acme Boreholes', 'personal_team' => false]);
        $owner->switchTeam($team);

        PlatformFeature::where('platform_key', 'infodot')->where('key', 'bookings')->update(['state' => 'available']);
        $page = $this->actingAs($owner)->get(route('business.booking.settings', $team))->assertOk()->getContent();
        foreach (['min_notice_hours', 'horizon_days', 'cancel_cutoff_hours'] as $field) {
            $this->assertMatchesRegularExpression('/<input[^>]*name="'.$field.'"[^>]*required/', $page);
        }

        $this->actingAs($owner)->get(route('onboarding.business', ['another' => 1]))
            ->assertSee('name="document" accept=".pdf,.txt,application/pdf,text/plain" required', false);
    }

    public function test_a_browser_cannot_point_a_component_at_another_solution_or_platform(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs(User::factory()->create())->test(PlatformLink::class, ['platform' => 'tasks'])->set('platform', 'mines');
    }

    public function test_the_solution_id_is_locked_too(): void
    {
        $this->assertNotEmpty((new \ReflectionProperty(SolutionConfirmations::class, 'solutionId'))->getAttributes(Locked::class));
    }
}
