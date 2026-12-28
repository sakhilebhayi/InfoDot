<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessKind;
use App\Models\CustomerMethodSetAside;
use App\Models\GuidanceResult;
use App\Models\PlatformFeature;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\CustomerFit;
use App\Services\Processes\ProcessService;
use App\Support\BusinessKinds;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Customer acquisition C2 (owner brief 2026-12-27): which ways of finding customers suit a business, in what order, and why. */
class CustomerFitTest extends TestCase
{
    use RefreshDatabase;

    private function load(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path(CustomerMethods::FILES))] as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::whereIn('slug', CustomerMethods::slugs())->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function switchOn(): void
    {
        PlatformFeature::where('platform_key', 'infodot')->where('key', 'find_customers')->sole()->update(['state' => PlatformFeature::AVAILABLE]);
    }

    /** @return array{0: User, 1: Team} */
    private function business(?string $kind = null, array $profile = []): array
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();
        if ($kind !== null) {
            BusinessKind::choose($team, $owner, $kind);
        }
        if ($profile !== []) {
            $team->profile()->updateOrCreate([], $profile);
        }

        return [$owner, $team->fresh()];
    }

    /** @return array<string, list<string>> the slugs in each list */
    private function order(?string $kind, ?string $have, bool $spend = true, ?Team $team = null): array
    {
        $order = app(CustomerFit::class)->order(['kind' => $kind, 'have' => $have, 'spend' => $spend], CustomerMethods::published(), $team);

        return array_map(fn (array $ways): array => array_map(fn (array $way): string => $way['template']->slug, $ways), $order);
    }

    public function test_the_file_covers_every_kind_and_every_way_and_nothing_else(): void
    {
        $file = CustomerFit::file();
        $slugs = CustomerMethods::slugs();

        $this->assertSame([], array_values(array_diff(array_keys(BusinessKinds::all()), array_keys($file['buyers']))), 'a kind of business without buyers');
        $this->assertEqualsCanonicalizing($slugs, array_keys($file['rules']));
        foreach ($file['buyers'] as $kind => $buyers) {
            $this->assertNotSame([], $buyers, $kind);
            $this->assertSame([], array_diff($buyers, ['homes', 'businesses', 'passers_by', 'government', 'online']), $kind);
        }
        foreach ($file['by_hand'] as $kind => $ways) {
            $this->assertNotNull(BusinessKinds::find($kind), $kind);
            $this->assertSame([], array_values(array_diff(array_keys($ways), $slugs)), $kind);
        }
        foreach ($file['rules'] as $slug => $rules) {
            $this->assertSame([], end($rules)['when'], $slug.' has no last rule');
            foreach ($rules as $rule) {
                $this->assertContains($rule['label'], ['fits', 'later', 'unlikely'], $slug);
                $this->assertSame($rule['label'] === 'fits', isset($rule['rank']), $slug);
                $this->assertSame([], array_diff(array_keys($rule['when']), ['stage', 'jobs', 'stock', 'premises', 'buyers']), $slug);
            }
        }
    }

    public function test_the_reasons_are_plain_and_never_say_how_well_a_way_works(): void
    {
        $file = CustomerFit::file();
        $reasons = [...array_merge(...array_map(fn (array $rules): array => array_column($rules, 'reason'), array_values($file['rules']))), ...array_merge(...array_map('array_values', array_values($file['by_hand'])))];

        foreach ($reasons as $reason) {
            $this->assertNotSame('', trim($reason));
            $this->assertLessThanOrEqual(130, mb_strlen($reason), $reason);
            $this->assertDoesNotMatchRegularExpression('/[–—%]|\b(best|most|free|teams?|guarantee\w*|proven|always|never)\b/iu', $reason);
        }
    }

    public function test_every_kind_of_business_gets_a_place_to_begin_with_or_without_customers(): void
    {
        $this->load();

        foreach (array_keys(BusinessKinds::all()) as $kind) {
            foreach (['no', 'yes', null] as $have) {
                $order = $this->order($kind, $have);
                $this->assertCount(CustomerFit::START_WITH, $order['start'], $kind.' '.$have);
                $this->assertEqualsCanonicalizing(CustomerMethods::slugs(), array_merge(...array_values($order)), $kind.': every way is somewhere, once');
            }
        }
    }

    public function test_the_order_follows_the_kind_of_business_and_whether_it_has_customers(): void
    {
        $this->load();

        $this->assertSame(['getting-found-on-google-maps', 'asking-customers-for-introductions', 'working-with-referral-partners'], $this->order('plumbing', 'yes')['start']);
        $this->assertSame('asking-customers-for-introductions', $this->order('consulting', 'yes')['start'][0]);
        $this->assertSame('setting-up-a-website-and-online-presence', $this->order('graphic-design', 'yes')['start'][0]);

        // Without customers there is nobody to ask for an introduction, a review or a call.
        $new = $this->order('plumbing', 'no');
        $this->assertSame('finding-your-first-customers', $new['start'][0]);
        foreach (['asking-customers-for-introductions', 'earning-customer-reviews', 'phoning-people-who-agreed-to-a-call', 'keeping-customers-coming-back'] as $slug) {
            $this->assertContains($slug, $new['later']);
        }

        // A shop sells to the public: no visits to offices, no tenders.
        $shop = $this->order('shop', 'yes');
        foreach (['visiting-businesses-to-sell', 'networking-to-find-customers', 'bidding-for-a-government-tender'] as $slug) {
            $this->assertContains($slug, $shop['unlikely']);
        }

        // Google does not list a business that never meets its customers.
        $this->assertContains('getting-found-on-google-maps', $this->order('online-shop', 'yes')['unlikely']);
        $this->assertContains('planning-and-running-a-marketing-campaign', $this->order('shop', 'yes', false)['later']);
        $this->assertNotContains('planning-and-running-a-marketing-campaign', $shop['later']);
    }

    public function test_what_a_business_says_about_itself_comes_before_what_is_usual(): void
    {
        $this->load();
        [, $shop] = $this->business('shop', ['stage' => 'growing', 'business_model' => 'businesses']);
        $answers = app(CustomerFit::class)->answersOf($shop);
        $this->assertSame(['kind' => 'shop', 'have' => 'yes', 'spend' => true], $answers);

        $order = $this->order('shop', 'yes', true, $shop);
        $this->assertNotContains('visiting-businesses-to-sell', $order['unlikely']);
        // "Growing" is more than "has customers": its own stage is used.
        $this->assertContains('entering-a-new-market-or-area', [...$order['start'], ...$order['fits']]);
        // Another kind chosen on the page is not mixed with the business's own facts.
        $this->assertSame($this->order('restaurant', 'yes'), $this->order('restaurant', 'yes', true, $shop));
    }

    public function test_a_visitor_sees_the_order_with_reasons_and_nothing_is_kept(): void
    {
        $this->load();
        $this->switchOn();

        $this->get(route('find-customers'))->assertOk()->assertSee('What kind of business?')->assertSee('Where are you now?')->assertDontSee('noindex', false);
        $this->get(route('find-customers', ['kind' => 'plumbing', 'have' => 'yes']))->assertOk()
            ->assertSee('Start with one of these')->assertSee('Somebody with a burst pipe searches for a plumber nearby.')
            ->assertSee('Less likely to suit you')->assertSee('noindex', false)
            ->assertDontSee('Where are you now?')->assertDontSee('Not for us')->assertDontSee('told InfoDot');
        $this->assertDatabaseCount('business_kinds', 0);

        // An answer the page does not offer is as if it was not given.
        $this->get(route('find-customers', ['kind' => 'nonsense', 'have' => ['x']]))->assertOk()->assertSee('Choose the kind of business')->assertSee('Where are you now?');
        $this->get(route('find-customers', ['kind' => 'plumbing', 'all' => 1]))->assertOk()->assertSee('All the ways');
    }

    public function test_a_business_sees_its_own_order_and_can_set_a_way_aside_and_bring_it_back(): void
    {
        $this->load();
        $this->switchOn();
        [$owner, $team] = $this->business('plumbing', ['stage' => 'running']);
        $slug = 'working-with-referral-partners';

        $this->actingAs($owner)->get(route('find-customers'))->assertOk()->assertSee('Filled in from what')->assertSee('Not for us')->assertDontSee('Set aside by your business');
        $this->actingAs($owner)->post(route('business.customer-methods.set-aside', [$team, $slug]))->assertRedirect(route('find-customers'));
        $this->actingAs($owner)->post(route('business.customer-methods.set-aside', [$team, $slug]))->assertRedirect();
        $this->assertSame(1, CustomerMethodSetAside::where('team_id', $team->id)->count());
        $this->assertSame([$slug], $this->order('plumbing', 'yes', true, $team)['aside']);
        $this->actingAs($owner)->get(route('find-customers'))->assertSee('Set aside by your business')->assertSee('Bring back');

        // A colleague sees the list and does not change it; nobody else reaches it; an unknown way is refused.
        $member = User::factory()->create();
        $team->users()->attach($member, ['role' => 'member']);
        $member->forceFill(['current_team_id' => $team->id])->save();
        $this->actingAs($member)->get(route('find-customers'))->assertOk()->assertSee('Set aside by your business')->assertDontSee('Not for us');
        $this->actingAs($member)->post(route('business.customer-methods.bring-back', [$team, $slug]))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('business.customer-methods.bring-back', [$team, $slug]))->assertNotFound();
        $this->actingAs($owner)->post(route('business.customer-methods.set-aside', [$team, 'monthly-stock-count']))->assertNotFound();

        $this->actingAs($owner)->post(route('business.customer-methods.bring-back', [$team, $slug]))->assertRedirect();
        $this->assertSame([], $this->order('plumbing', 'yes', true, $team)['aside']);
    }

    public function test_what_the_business_said_about_a_way_it_tried_moves_it(): void
    {
        $this->load();
        PlatformFeature::where('platform_key', 'infodot')->where('key', 'did_it_work')->sole()->update(['state' => PlatformFeature::AVAILABLE]);
        [$owner, $team] = $this->business('plumbing', ['stage' => 'running']);
        $answers = ['kind' => 'plumbing', 'have' => 'yes', 'spend' => true];
        $slugs = fn (?User $viewer): array => array_map(fn (array $ways): array => array_map(fn (array $way): string => $way['template']->slug, $ways),
            app(CustomerFit::class)->order($answers, CustomerMethods::published(), $team, $viewer));
        $said = function (string $slug, string $result) use ($owner, $team): GuidanceResult {
            $service = app(ProcessService::class);
            $process = $service->approve($service->createFromTemplate($team, $owner, ProcessTemplate::where('slug', $slug)->sole())->draft, $owner);
            $run = $service->startRun($process, $owner, 'A run', []);
            $run->forceFill(['status' => ProcessRun::DONE])->save();

            return GuidanceResult::create(['team_id' => $team->id, 'run_id' => $run->id, 'result' => $result]);
        };

        $said('getting-found-on-google-maps', GuidanceResult::FAILED);
        $worked = $said('visiting-businesses-to-sell', GuidanceResult::WORKED);
        $said('working-with-referral-partners', GuidanceResult::NOT_YET);

        $order = $slugs($owner);
        $this->assertSame('visiting-businesses-to-sell', $order['start'][0]);
        $this->assertContains('getting-found-on-google-maps', $order['later']);
        $this->assertContains('working-with-referral-partners', $order['start']);

        // Somebody who may not see the work is not told what came of it.
        $this->assertSame('getting-found-on-google-maps', $slugs(User::factory()->create())['start'][0]);
        $this->assertSame('getting-found-on-google-maps', $slugs(null)['start'][0]);

        $worked->update(['result' => GuidanceResult::PARTLY]);
        $this->assertSame('visiting-businesses-to-sell', $slugs($owner)['start'][0]);
    }

    public function test_setting_aside_is_closed_with_the_page(): void
    {
        PlatformFeature::where('platform_key', 'infodot')->where('key', 'find_customers')->sole()->update(['state' => PlatformFeature::DEVELOPMENT]);
        [$owner, $team] = $this->business();

        $this->actingAs($owner)->post(route('business.customer-methods.set-aside', [$team, 'getting-found-on-google-maps']))->assertNotFound();
        $this->assertDatabaseCount('customer_method_set_asides', 0);
    }
}
