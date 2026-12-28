<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\PlatformFeature;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/** "Find your customers" (customer acquisition C1): closed until it is switched on, and then only what a moderator published. */
class FindCustomersPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path(CustomerMethods::FILES)) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    private function switchOn(): void
    {
        PlatformFeature::where('platform_key', 'infodot')->where('key', 'find_customers')->sole()->update(['state' => PlatformFeature::AVAILABLE]);
        // The sitemap is kept for a while.
        Cache::flush();
    }

    private function publish(string ...$slugs): void
    {
        $this->assertSame(count($slugs), ProcessTemplate::query()->whereIn('slug', $slugs)->update(['status' => ProcessTemplate::PUBLISHED]));
    }

    private function main(string $html): string
    {
        return html_entity_decode(Str::before(Str::after($html, '<main'), '</main>'), ENT_QUOTES | ENT_HTML5);
    }

    public function test_the_page_is_closed_and_nothing_points_to_it_until_it_is_switched_on(): void
    {
        $this->publish('getting-found-on-google-maps');
        PlatformFeature::where('platform_key', 'infodot')->where('key', 'find_customers')->sole()->update(['state' => PlatformFeature::DEVELOPMENT]);

        $this->get(route('find-customers'))->assertNotFound();
        $this->get(route('process-library'))->assertOk()->assertDontSee(route('find-customers'));
        $this->get('/sitemap.xml')->assertOk()->assertDontSee(route('find-customers'));

        $this->switchOn();

        $this->get(route('find-customers'))->assertOk();
        $this->get(route('process-library'))->assertOk()->assertSee(route('find-customers'));
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('find-customers'));
    }

    public function test_only_published_ways_are_shown_and_the_empty_page_says_so(): void
    {
        $this->switchOn();
        $empty = $this->main((string) $this->get(route('find-customers'))->assertOk()->assertSee('being checked before they are published')->getContent());
        $this->assertStringNotContainsString('All the ways', $empty);

        $this->publish('getting-found-on-google-maps', 'visiting-businesses-to-sell');
        $html = $this->main((string) $this->get(route('find-customers'))->assertOk()->getContent());

        $this->assertStringContainsString('href="'.route('process-library.show', 'getting-found-on-google-maps').'"', $html);
        $this->assertStringContainsString('You have no customers yet', $html);
        $this->assertStringContainsString('A short written check first', $html);
        $this->assertStringContainsString('You need a person’s permission before you market', str_replace('In South Africa you need', 'You need', $html));
        // Not published: neither the way nor a heading with nothing under it.
        $this->assertStringNotContainsString('networking-to-find-customers', $html);
        $this->assertStringNotContainsString('You have a few customers', $html);
        $this->assertStringNotContainsString('People you know and meet', $html);
    }

    public function test_inside_a_business_a_way_opens_there_and_its_words_go_into_the_businesss_own_process(): void
    {
        $this->switchOn();
        $slug = 'getting-found-on-google-maps';
        $this->publish($slug);
        $template = ProcessTemplate::where('slug', $slug)->sole();
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $page = route('business.processes.template', [$team, $template]);
        $this->actingAs($owner)->get(route('find-customers'))->assertOk()->assertSee('href="'.e($page).'"', false);
        $this->actingAs($owner)->get($page)->assertOk()->assertSee('Putting it into practice')->assertSee('Words you can use');

        $this->actingAs($owner)->post(route('business.processes.template.use', [$team, $template]), ['level' => 'essential'])->assertSessionHasNoErrors()->assertRedirect();

        $version = BusinessProcess::where('team_id', $team->id)->sole()->versions()->sole();
        foreach (ProcessShape::EXTRA_SECTIONS as $field) {
            $this->assertSame($template->{$field}, $version->{$field}, $field);
        }
    }

    public function test_the_public_page_of_a_way_shows_its_words_after_the_steps_and_an_ordinary_process_shows_none(): void
    {
        $slug = 'visiting-businesses-to-sell';
        $this->publish($slug);
        $html = $this->main((string) $this->get(route('process-library.show', $slug))->assertOk()->getContent());

        foreach (['Examples', 'Words you can use', 'If it is not working', 'How to do it better'] as $heading) {
            $this->assertStringContainsString('<dt>'.$heading.'</dt>', $html);
        }
        $this->assertLessThan(strpos($html, 'Putting it into practice'), strpos($html, 'Choose one area and one kind of business'));

        TemplateDrafts::load(database_path('processes/templates_batch5_c.php'));
        $this->publish('finding-your-first-customers');
        $this->get(route('process-library.show', 'finding-your-first-customers'))->assertOk()->assertDontSee('Putting it into practice');
    }
}
