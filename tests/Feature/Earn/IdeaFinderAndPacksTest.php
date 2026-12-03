<?php

namespace Tests\Feature\Earn;

use App\Actions\Jetstream\DeleteUser;
use App\Models\BusinessPack;
use App\Models\BusinessPackSuggestion;
use App\Models\IdeaFinderResult;
use App\Models\PlatformFeature;
use App\Models\User;
use App\Support\BusinessTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R-76 P2: the idea finder, the first five business packs and their review queue. */
class IdeaFinderAndPacksTest extends TestCase
{
    use RefreshDatabase;

    private const ANSWERS = ['skills' => ['design', 'writing'], 'enjoys' => ['creative'], 'hours' => '3', 'budget' => '0', 'device' => 'phone', 'place' => 'both'];

    private function open(string ...$keys): void
    {
        PlatformFeature::query()->where('platform_key', 'infodot')->whereIn('key', $keys)->update(['state' => PlatformFeature::AVAILABLE]);
    }

    private function reviewer(): User
    {
        $u = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $u->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        return $u;
    }

    private function publishAll(): void
    {
        $reviewer = $this->reviewer();
        foreach (BusinessPack::all() as $pack) {
            $this->actingAs($reviewer)->post(route('earn.review.publish', $pack))->assertRedirect();
        }
        $this->app['auth']->forgetGuards();
    }

    public function test_the_first_five_packs_arrive_as_drafts_that_nobody_can_see(): void
    {
        $this->open('idea_finder', 'business_packs');

        $this->assertGreaterThanOrEqual(5, BusinessPack::count());
        $this->assertSame(BusinessPack::count(), BusinessPack::where('status', BusinessPack::IN_REVIEW)->count());
        $this->assertDatabaseHas('business_packs', ['slug' => 'online-tutor']);
        $this->get(route('earn.packs'))->assertOk()->assertSee('No packs are published yet');
        $this->get(route('earn.pack', 'online-tutor'))->assertNotFound();
    }

    public function test_every_part_is_a_404_until_its_feature_is_open(): void
    {
        $this->get(route('earn'))->assertNotFound();
        $this->get(route('earn.finder'))->assertNotFound();
        $this->get(route('earn.packs'))->assertNotFound();
        $this->assertNotContains('earn', array_column(BusinessTools::journey(), 'key'));

        $this->open('idea_finder');
        $this->get(route('earn'))->assertOk()->assertSee('Find an idea that fits you')->assertDontSee('Pick a ready-made business');
        $this->assertContains('earn', array_column(BusinessTools::journey(), 'key'));
    }

    public function test_only_a_reviewer_with_two_factor_reaches_the_queue_and_publishing_shows_the_pack(): void
    {
        $this->open('business_packs');
        $plain = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->actingAs($plain)->get(route('earn.review'))->assertNotFound();
        $this->actingAs($plain)->post(route('earn.review.publish', 'online-tutor'))->assertNotFound();

        $noTwoFactor = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $noTwoFactor->forceFill(['is_moderator' => true])->save();
        $this->actingAs($noTwoFactor)->get(route('earn.review'))->assertNotFound();

        $reviewer = $this->reviewer();
        $this->actingAs($reviewer)->get(route('earn.review'))->assertOk()->assertSee('Online tutor');
        $this->actingAs($reviewer)->post(route('earn.review.publish', 'online-tutor'), ['note' => 'Checked prices and tax notes.'])->assertRedirect(route('earn.review'));

        $pack = BusinessPack::where('slug', 'online-tutor')->firstOrFail();
        $this->assertSame(BusinessPack::PUBLISHED, $pack->status);
        $this->assertSame($reviewer->id, $pack->reviewed_by_user_id);

        $this->app['auth']->forgetGuards();
        $this->get(route('earn.pack', $pack))->assertOk()->assertSee('Your first customer')->assertSee('Legal and tax')->assertSee('not promises');
    }

    public function test_editing_a_published_pack_takes_it_back_to_review(): void
    {
        $this->open('business_packs');
        $this->publishAll();
        $reviewer = $this->reviewer();
        $pack = BusinessPack::where('slug', 'online-tutor')->firstOrFail();
        $before = $pack->version; // the upgrade migration (2026-12-03) already moved the first ten packs to version 2
        $words = ['title' => $pack->title, 'offer' => 'You help learners with one subject, online.'] + collect(BusinessPack::SECTIONS)->keys()->mapWithKeys(fn ($k) => [$k => $pack->getAttribute($k)])->all();

        $this->actingAs($reviewer)->post(route('earn.review.update', $pack), $words)->assertRedirect();

        $pack->refresh();
        $this->assertSame(BusinessPack::IN_REVIEW, $pack->status);
        $this->assertSame($before + 1, $pack->version);
        $this->get(route('earn.pack', $pack))->assertNotFound();
    }

    public function test_the_idea_finder_works_signed_out_and_keeps_nothing(): void
    {
        $this->open('idea_finder', 'business_packs');
        $this->publishAll();

        $this->get(route('earn.finder'))->assertOk()->assertSee('What are you good at?');
        $html = $this->post(route('earn.find'), self::ANSWERS)->assertOk()->assertSee('Ideas that fit you')->assertSee('Why it fits')->assertSee('Your first three steps')->getContent();

        $this->assertStringContainsString('Flyer, menu and poster designer', $html);
        $this->assertStringContainsString('Social media manager', $html);
        $this->assertStringNotContainsString('Online tutor', $html, 'no teaching skill was chosen');
        $this->assertStringContainsString('Sign in', $html);
        $this->assertSame(0, IdeaFinderResult::count());
    }

    public function test_a_phone_only_person_is_never_offered_a_pack_that_needs_a_laptop(): void
    {
        $this->open('idea_finder');
        BusinessPack::where('slug', 'cv-linkedin-writer')->update(['status' => 'published', 'starts_with' => 'laptop']);

        $this->post(route('earn.find'), ['skills' => ['writing'], 'hours' => '10', 'budget' => '0', 'device' => 'phone', 'place' => 'both'])
            ->assertOk()->assertDontSee('CV and LinkedIn writer');
        $this->post(route('earn.find'), ['skills' => ['writing'], 'hours' => '10', 'budget' => '0', 'device' => 'laptop', 'place' => 'both'])
            ->assertOk()->assertSee('CV and LinkedIn writer');
    }

    public function test_the_questionnaire_needs_at_least_one_skill(): void
    {
        $this->open('idea_finder');
        $this->post(route('earn.find'), ['hours' => '3', 'budget' => '0', 'device' => 'phone', 'place' => 'both'])->assertSessionHasErrors('skills');
        $this->post(route('earn.find'), ['skills' => ['hacking'], 'hours' => '3', 'budget' => '0', 'device' => 'phone', 'place' => 'both'])->assertSessionHasErrors('skills.0');
    }

    public function test_saving_keeps_the_answers_for_the_person_only_until_they_delete_them(): void
    {
        $this->open('idea_finder', 'business_packs');
        $this->publishAll();
        $user = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->post(route('earn.find'), self::ANSWERS)->assertOk()->assertSee('Save these ideas');
        $this->actingAs($user)->post(route('earn.save'))->assertRedirect(route('earn'));

        $saved = IdeaFinderResult::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(['design', 'writing'], $saved->answers['skills']);
        $this->assertContains('flyer-menu-designer', $saved->pack_slugs);
        $this->actingAs($user)->get(route('earn'))->assertSee('Your saved ideas')->assertSee('Flyer, menu and poster designer');
        $this->actingAs($user)->get(route('earn.export'))->assertOk();

        $other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->actingAs($other)->post(route('earn.forget', $saved->id));
        $this->assertDatabaseHas('idea_finder_results', ['id' => $saved->id]);

        $this->actingAs($user)->post(route('earn.forget', $saved->id))->assertRedirect();
        $this->assertDatabaseMissing('idea_finder_results', ['id' => $saved->id]);
    }

    public function test_saved_ideas_go_when_the_account_goes(): void
    {
        $this->open('idea_finder', 'business_packs');
        $this->publishAll();
        $user = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->actingAs($user)->post(route('earn.find'), self::ANSWERS);
        $this->actingAs($user)->post(route('earn.save'));

        app(DeleteUser::class)->delete($user->fresh());
        $this->assertSame(0, IdeaFinderResult::count());
    }

    public function test_people_rate_once_and_suggestions_reach_the_reviewers(): void
    {
        $this->open('business_packs');
        $this->publishAll();
        $user = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $pack = BusinessPack::where('slug', 'online-tutor')->firstOrFail();

        $this->actingAs($user)->post(route('earn.pack.rate', $pack), ['score' => 4])->assertRedirect();
        $this->actingAs($user)->post(route('earn.pack.rate', $pack), ['score' => 5])->assertRedirect();
        $this->assertDatabaseCount('business_pack_ratings', 1);

        $this->actingAs($user)->post(route('earn.pack.suggest', $pack), ['suggestion' => 'Add the Dot.Tutor review step for new tutors.'])->assertSessionHasNoErrors();
        $this->actingAs($this->reviewer())->get(route('earn.review'))->assertSee('Add the Dot.Tutor review step');
        $this->assertSame(1, BusinessPackSuggestion::count());
    }

    public function test_no_pack_promises_income_and_every_pack_has_tax_notes(): void
    {
        foreach (BusinessPack::all() as $pack) {
            $text = strtolower(implode(' ', [$pack->offer, $pack->price_note, $pack->first_1000]));
            foreach (['guarantee', 'guaranteed', 'easy money', 'get rich'] as $phrase) {
                $this->assertStringNotContainsString($phrase, $text, $pack->slug);
            }
            $this->assertStringContainsString('example', strtolower($pack->price_note), $pack->slug.' labels its prices as examples');
            $this->assertStringContainsString('SARS', $pack->legal_tax, $pack->slug.' says when to register for tax');
        }
    }
}
