<?php

namespace Tests\Feature\Guide;

use App\Models\Team;
use App\Models\User;
use App\Services\Guide\GuideQuestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business Guide question storage (owner 2026-12-26): the question and the page are kept, the link to the person for 30 days only,
 * and the Privacy Policy says so.
 */
class GuideQuestionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Ndlovu Plumbing']);
        $this->owner->forceFill(['current_team_id' => $team->id])->save();
    }

    private function switchOn(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'available']);
    }

    public function test_a_question_is_kept_with_the_path_of_the_page_and_whether_it_was_answered(): void
    {
        $this->switchOn();

        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'change my password', 'here' => route('profile.edit').'?tab=security'])->assertOk();
        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'zzqx wobble frum'])->assertOk();

        $rows = DB::table('guide_questions')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame($this->owner->id, (int) $rows[0]->user_id);
        $this->assertSame('change my password', $rows[0]->question);
        $this->assertSame(parse_url(route('profile.edit'), PHP_URL_PATH), $rows[0]->page);
        $this->assertTrue((bool) $rows[0]->found);
        $this->assertNull($rows[1]->page);
        $this->assertFalse((bool) $rows[1]->found);
    }

    public function test_a_page_outside_infodot_is_not_kept(): void
    {
        $this->switchOn();

        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'change my password', 'here' => 'https://elsewhere.example/secret/path'])->assertOk();

        $this->assertNull(DB::table('guide_questions')->value('page'));
    }

    public function test_switched_off_nothing_is_kept(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_guide')->update(['state' => 'development']);
        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'change my password'])->assertNotFound();

        $this->assertSame(0, DB::table('guide_questions')->count());
    }

    public function test_after_30_days_the_link_to_the_person_is_removed_and_the_question_kept(): void
    {
        $this->switchOn();
        DB::table('guide_questions')->insert([
            ['user_id' => $this->owner->id, 'question' => 'old one', 'page' => '/home', 'found' => true, 'created_at' => now()->subDays(31)],
            ['user_id' => $this->owner->id, 'question' => 'recent one', 'page' => '/home', 'found' => true, 'created_at' => now()->subDays(29)],
        ]);

        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'change my password'])->assertOk();

        $this->assertNull(DB::table('guide_questions')->where('question', 'old one')->value('user_id'));
        $this->assertSame($this->owner->id, (int) DB::table('guide_questions')->where('question', 'recent one')->value('user_id'));
        $this->assertSame(3, DB::table('guide_questions')->count());
        $this->assertSame(0, app(GuideQuestions::class)->unlinkOld());
    }

    public function test_deleting_the_account_removes_the_link_at_once(): void
    {
        $this->switchOn();
        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'change my password'])->assertOk();

        DB::table('guide_questions')->update(['user_id' => $this->owner->id]);
        $this->owner->tokens()->delete();
        DB::table('users')->where('id', $this->owner->id)->delete();

        $this->assertNull(DB::table('guide_questions')->value('user_id'));
        $this->assertSame(1, DB::table('guide_questions')->count());
    }

    public function test_the_privacy_policy_explains_what_the_guide_keeps(): void
    {
        $text = html_entity_decode(strip_tags((string) $this->followingRedirects()->get('/policy')->assertOk()->getContent()), ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString('answer the questions you ask the Business Guide', $text);
        $this->assertStringContainsString('5. The Business Guide', $text);
        $this->assertStringContainsString('For 30 days it is also linked to your account.', $text);
        $this->assertStringContainsString('does not send your question to any other company', $text);
        $this->assertStringContainsString('linked to your account for 30 days, then keep them without any link to you', $text);
        $this->assertSame(30, GuideQuestions::UNLINK_AFTER_DAYS);
    }

    public function test_the_panel_says_questions_are_kept_and_links_the_policy(): void
    {
        $this->switchOn();

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('We keep your questions to improve InfoDot, as the', false)
            ->assertSee(route('policy'), false);
    }
}
