<?php

namespace Tests\Feature;

use App\Http\Controllers\HomepageEventController;
use App\Models\OnboardingEvent;
use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Growth\OnboardingFunnel;
use App\Support\HomepageVersions;
use App\Support\NextSteps;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Jetstream;
use Tests\TestCase;

/**
 * Owner brief, 2026-12-27: the next step page. The hero shows only what the published library holds, both ways in are in it, the situation a
 * visitor chooses goes with them to the company form, and every homepage is counted on its own so they can be compared.
 */
class HomepageNextStepTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605'];

    protected function setUp(): void
    {
        parent::setUp();
        HomepageVersions::choose('next', null);
    }

    private function publish(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->whereIn('slug', array_column((array) config('homepage.next_steps'), 'process'))->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function signUp(string $email): User
    {
        $this->post('/register', [
            'name' => 'Sign Up', 'email' => $email, 'password' => 'green-kettle-river-9', 'password_confirmation' => 'green-kettle-river-9',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ])->assertRedirect();

        return User::where('email', $email)->sole();
    }

    private function counted(string $event): int
    {
        return (int) DB::table('homepage_events')->where('event', $event)->sum('count');
    }

    public function test_the_hero_says_what_infodot_is_and_holds_both_ways_in(): void
    {
        $this->publish();
        $html = (string) $this->get('/')->assertOk()->getContent();
        $hero = substr($html, (int) strpos($html, '<section class="nx"'), (int) strpos($html, 'class="ho-promise"') - (int) strpos($html, '<section class="nx"'));

        $this->assertSame(1, substr_count($html, '<h1'));
        foreach ((array) config('homepage.next_steps') as $key => $situation) {
            $this->assertStringContainsString('<span data-nx-for="'.$key.'">'.e($situation['headline']).'</span>', $hero);
            $this->assertStringContainsString(e($situation['description']), $hero);
        }
        $this->assertStringContainsString('InfoDot gives you step-by-step business processes, researched answers and connected tools', $hero);
        $this->assertStringContainsString('href="'.route('register', ['from' => 'hero']).'"', $hero);
        $this->assertStringContainsString('href="'.route('login').'"', $hero);
        $this->assertStringNotContainsString('Where is your business today?', $html, 'the hero already asks it');
        $this->assertStringNotContainsString('Set up your office', $html);
        $this->assertStringNotContainsString('ho-chain', $html, 'one row of six is enough');
        $this->assertSame(1, substr_count($hero, 'fetchpriority="high"'), 'only the first photograph is fetched with the page');
        $this->assertSame(5, substr_count($hero, 'loading="lazy"'));
        $this->assertStringContainsString('aria-label="Pause the slides"', $hero, 'slides that change by themselves can be stopped');
    }

    public function test_every_situation_opens_a_published_process_with_its_real_first_step(): void
    {
        $this->publish();
        $html = html_entity_decode((string) $this->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
        $situations = NextSteps::get();

        $this->assertSame(array_keys((array) config('homepage.next_steps')), array_column($situations, 'key'));
        foreach ($situations as $situation) {
            $template = ProcessTemplate::published()->where('slug', $situation['slug'])->sole();
            $this->assertSame(config('homepage.next_steps.'.$situation['key'].'.stage'), $situation['stage'], $situation['key'].' names a stage the company form offers, or none');
            $this->assertStringContainsString($situation['says'], $html);
            $this->assertStringContainsString('href="'.route('process-library.show', $situation['slug']).'"', $html);
            $this->assertStringContainsString('See all '.count($template->steps).' steps', $html);
            $this->assertStringContainsString('<strong>'.$template->steps[0]['title'].'</strong>', $html);
        }
    }

    /** The stylesheet shows a sheet by its situation's key, so a new situation needs its line there. */
    public function test_every_situation_has_its_rule_in_the_stylesheet_and_its_photograph(): void
    {
        $css = (string) file_get_contents(resource_path('css/infodot/49-home-next.css'));
        foreach ((array) config('homepage.next_steps') as $key => $situation) {
            $this->assertStringContainsString(".nx:has([value='$key']:checked) [data-nx-for='$key']", $css);
            $this->assertStringContainsString("[value='$key']:checked) [data-nx-photo='$key']", $css);
            $this->assertStringContainsString("is-ready:has([value='$key']:checked) .nx__media [data-nx-photo='$key']", $css);
            $this->assertFileExists(resource_path("img/pages/next-$key-800.jpg"));
        }
    }

    public function test_a_process_that_is_not_published_is_left_out(): void
    {
        $this->publish();
        ProcessTemplate::where('slug', 'writing-standard-operating-procedures')->update(['status' => ProcessTemplate::IN_REVIEW, 'updated_at' => now()->addMinute()]);

        $this->get('/')->assertOk()->assertDontSee('data-nx-for="operations"', false)->assertSee('data-nx-for="starting"', false);
    }

    public function test_without_a_library_the_hero_still_stands(): void
    {
        $this->get('/')->assertOk()->assertSee('What if your business idea could become your next source of income?')->assertDontSee('Is your business running the way it should?')->assertSee('Create your account')->assertDontSee('nx-where', false)->assertSee('Where is your business today?');
    }

    public function test_a_member_is_greeted_and_not_asked_to_join(): void
    {
        $member = User::factory()->create(['name' => 'Thandi Mokoena', 'email_verified_at' => now()]);
        $this->actingAs($member)->get('/')->assertOk()->assertSee('Welcome back, Thandi.')->assertDontSee('Create your account')->assertDontSee('data-home-shown', false);
    }

    public function test_the_chosen_situation_is_filled_in_on_the_company_form(): void
    {
        $this->get('/register?from=hero&stage=starting')->assertOk();
        $user = $this->signUp('stage@example.com');
        $user->forceFill(['email_verified_at' => now()])->save();

        $html = (string) $this->actingAs($user)->get(route('onboarding.business'))->assertOk()->assertSee('From what you chose on the homepage.')->getContent();
        $this->assertMatchesRegularExpression('/<option value="starting"\s+selected/', $html);
    }

    public function test_a_stage_that_is_not_offered_is_ignored(): void
    {
        $this->get('/register?stage=<script>')->assertOk();
        $this->assertNull(session('signup.stage'));
        $this->get('/register?stage[]=idea')->assertOk();
        $this->assertNull(session('signup.stage'));
    }

    public function test_every_homepage_says_which_one_it_is_and_its_presses_are_counted_apart(): void
    {
        foreach (HomepageVersions::keys() as $key) {
            HomepageVersions::choose($key, null);
            $this->get('/')->assertOk()->assertSee('data-home-shown="'.$key.'"', false);
            foreach (['shown', 'join', 'signin'] as $what) {
                $this->withHeaders(self::BROWSER)->post('/home/track/'.$what.'_'.$key)->assertNoContent();
            }
        }
        $this->post('/home/track/signedin_next')->assertNotFound();

        $this->assertSame(['shown' => 1, 'join' => 1, 'signin' => 1, 'signedin' => 0], HomepageEventController::byVersion()['story']);
        $this->assertNotContains('shown_story', array_column(HomepageEventController::totals(), 'event'), 'kept out of the shared list');
    }

    public function test_an_account_and_a_sign_in_are_counted_for_the_homepage_seen_before_them(): void
    {
        $this->get('/')->assertOk();
        $user = $this->signUp('seen@example.com');
        $this->assertSame('next', OnboardingEvent::where('user_id', $user->id)->where('step', 'account_created')->sole()->meta['home']);
        $this->assertSame(0, $this->counted('signedin_next'), 'the sign-in that follows a new account is not counted as one');
        $this->assertSame(1, app(OnboardingFunnel::class)->byHomepage()['next']['accounts']);

        $this->post('/logout');
        $this->get('/')->assertOk();
        $this->post('/login', ['email' => 'seen@example.com', 'password' => 'green-kettle-river-9'])->assertRedirect();
        $this->assertSame(1, $this->counted('signedin_next'));

        $this->post('/logout');
        $this->post('/login', ['email' => 'seen@example.com', 'password' => 'green-kettle-river-9'])->assertRedirect();
        $this->assertSame(1, $this->counted('signedin_next'), 'a sign-in that did not follow the homepage is not counted');
    }

    public function test_looking_at_it_from_the_switch_page_is_not_counted_and_the_growth_centre_compares_them(): void
    {
        $official = User::factory()->create(['email' => config('knowledge.official.email'), 'email_verified_at' => now(), 'is_platform_admin' => true]);

        $this->actingAs($official)->get(route('admin.homepage.preview', 'next'))->assertOk()->assertDontSee('data-home-shown', false);
        $this->actingAs($official)->get(route('admin.homepage'))->assertOk()->assertSee('The next step page')->assertSee('Live from 27 December 2026');
        $this->view('admin.growth._funnel', [
            'dropOffs' => [], 'funnel' => [], 'sources' => [], 'homepage' => HomepageEventController::totals(), 'capture' => [], 'insights' => null,
            'homepages' => array_replace_recursive(HomepageEventController::byVersion(), app(OnboardingFunnel::class)->byHomepage()),
        ])->assertSee('Homepages compared')->assertSee('The next step page');
    }

    /** Owner, 2026-12-27: the photographs must not take long on mobile data. A phone fetches the 640 copies. */
    public function test_the_photographs_stay_light(): void
    {
        $sizes = fn (string $copies): array => array_map(filesize(...), glob(resource_path("img/pages/next-*-$copies.webp")) ?: []);

        $this->assertCount(6, $sizes('640'), 'every slide has a copy for phones');
        $this->assertLessThan(150_000, array_sum($sizes('640')), 'all six together, on a phone');
        $this->assertLessThan(90_000, max($sizes('*')), 'no single copy is heavy');
    }
}
