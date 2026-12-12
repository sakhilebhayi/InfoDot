<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Journey\JourneyDeskFeature;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase C1: every library template sits on one of six journey levels inside the three stages, a moderator can move it
 * without unpublishing it, and the journey desk stays switched off until an administrator opens it.
 */
class JourneyLevelsTest extends TestCase
{
    use RefreshDatabase;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->moderator = User::factory()->create();
        $this->moderator->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    }

    /** @return array<string, array<string, mixed>> every template in the library's source files, by slug */
    private function library(): array
    {
        $all = [];
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            $all += (array) require (string) $file;
        }

        return $all;
    }

    public function test_every_library_template_has_exactly_one_known_level_and_the_file_names_nothing_else(): void
    {
        $levels = ProcessShape::journeyLevelsBySlug();
        $library = $this->library();

        $this->assertCount(112, $library);
        $this->assertSame([], array_values(array_diff(array_keys($library), array_keys($levels))), 'templates without a level');
        $this->assertSame([], array_values(array_diff(array_keys($levels), array_keys($library))), 'levels for templates that do not exist');

        foreach ($levels as $slug => $level) {
            $this->assertNotNull(ProcessShape::journeyLevel($level), $slug);
        }

        // Each of the six levels holds templates, and Business foundations and Setting up hold only Start templates.
        $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5, 6], array_values(array_unique($levels)));
        foreach ($library as $slug => $t) {
            if ($levels[$slug] <= 2) {
                $this->assertSame('start', ProcessShape::STAGE_OF_MATURITY[$t['maturity']] ?? $t['stage'] ?? null, $slug);
            }
        }
    }

    public function test_loading_sets_the_level_and_a_moderator_moves_it_without_unpublishing(): void
    {
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        $this->assertSame(0, ProcessTemplate::whereNull('journey_level')->count());
        $this->assertSame(1, ProcessTemplate::where('slug', 'registering-the-business')->value('journey_level'));

        $template = ProcessTemplate::where('slug', 'invoicing-and-following-up')->firstOrFail();
        $this->actingAs($this->moderator)->post(route('process-templates.review.publish', $template))->assertRedirect();
        $this->actingAs($this->moderator)->get(route('process-templates.review'))->assertOk()->assertSee('2. Setting up the business');

        $form = $template->fresh()->only(['title', 'function', 'stage', 'summary', 'review_months', 'steps', 'platforms', 'indicators', 'sources', ...array_keys(ProcessTemplate::SECTIONS)]);
        $this->actingAs($this->moderator)->get(route('process-templates.review.edit', $template))->assertOk()->assertSee('Journey level');
        $this->actingAs($this->moderator)->post(route('process-templates.review.update', $template), [...$form, 'journey_level' => 3])
            ->assertRedirect(route('process-templates.review.edit', $template))->assertSessionHas('status', 'Moved to level 3. Running the business.');

        $template->refresh();
        $this->assertSame(3, $template->journey_level);
        $this->assertSame(ProcessTemplate::PUBLISHED, $template->status);
        $this->assertSame(1, $template->version);

        $this->actingAs($this->moderator)->post(route('process-templates.review.update', $template), [...$form, 'journey_level' => 9])->assertSessionHasErrors('journey_level');
    }

    public function test_the_level_migration_never_overwrites_a_level_already_set(): void
    {
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        DB::table('process_templates')->where('slug', 'registering-the-business')->update(['journey_level' => 6]);

        $migration = require database_path('migrations/2026_12_10_600000_add_journey_level_to_process_templates.php');
        $migration->down();
        $migration->up();
        $this->assertSame(1, ProcessTemplate::where('slug', 'registering-the-business')->value('journey_level'));

        DB::table('process_templates')->where('slug', 'registering-the-business')->update(['journey_level' => 6]);
        foreach (ProcessShape::journeyLevelsBySlug() as $slug => $level) {
            DB::table('process_templates')->where('slug', $slug)->whereNull('journey_level')->update(['journey_level' => $level]);
        }
        $this->assertSame(6, ProcessTemplate::where('slug', 'registering-the-business')->value('journey_level'));
    }

    public function test_the_journey_desk_is_registered_switched_off(): void
    {
        $this->assertSame('development', DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->value('state'));
        $this->assertFalse((new JourneyDeskFeature)->available());

        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        $this->assertTrue((new JourneyDeskFeature)->available());
    }
}
