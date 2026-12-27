<?php

namespace Tests\Feature\Knowledge;

use App\Mail\JourneyMail;
use App\Models\Answer;
use App\Models\BusinessCategory;
use App\Models\Questions;
use App\Models\Team;
use App\Models\Topic;
use App\Models\User;
use App\Services\Knowledge\FieldQuestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Questions in a business's field that no business has shared its experience on yet (market brief, owner 2026-12-15): on the business
 * home, and in a one-off invitation email the owner sends by hand.
 */
class FieldQuestionsTest extends TestCase
{
    use RefreshDatabase;

    private User $official;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->official = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Ledger Lane Accountants']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $category = BusinessCategory::query()->firstOrCreate(['slug' => 'finance-and-accounting'], ['name' => 'Finance and accounting', 'sort' => 5, 'active' => true]);
        $this->team->categories()->attach($category);
        foreach (['money-and-cash-flow' => 'Money and cash flow', 'legal-and-compliance' => 'Legal and compliance', 'running-the-business' => 'Running the business'] as $slug => $name) {
            Topic::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'active' => true, 'sort_order' => 900]);
        }
    }

    private function ask(User $by, string $text, string $topic, string $visibility = 'public'): Questions
    {
        $q = Questions::withoutSyncingToSearch(fn () => Questions::create(['user_id' => $by->id, 'team_id' => $by->current_team_id, 'question' => $text, 'description' => 'x', 'status' => 0, 'visibility' => $visibility]));
        $q->topics()->attach(Topic::where('slug', $topic)->value('id'));

        return $q;
    }

    private function answer(Questions $q, User $by): void
    {
        Answer::create(['question_id' => $q->id, 'user_id' => $by->id, 'body' => 'What worked for us.', 'body_hash' => md5($q->id.'-'.$by->id), 'status' => Answer::PUBLISHED]);
    }

    public function test_only_questions_in_the_field_without_a_member_answer_are_offered_member_asked_first(): void
    {
        $library = $this->ask($this->official, 'How do I keep cash flowing in a slow month?', 'money-and-cash-flow');
        $this->answer($library, $this->official);
        $memberAsked = $this->ask(User::factory()->create(), 'How much cash should a small business keep?', 'money-and-cash-flow');
        $answered = $this->ask(User::factory()->create(), 'Should I pay myself a salary?', 'money-and-cash-flow');
        $this->answer($answered, User::factory()->create());
        $this->ask(User::factory()->create(), 'Do I need a liquor licence?', 'legal-and-compliance');
        $this->ask($this->owner, 'When do we file our own VAT?', 'money-and-cash-flow');
        $this->ask(User::factory()->create(), 'A private question about cash', 'money-and-cash-flow', 'private');

        $offered = app(FieldQuestions::class)->for($this->team)->pluck('question')->all();

        $this->assertSame(['How much cash should a small business keep?', 'How do I keep cash flowing in a slow month?'], $offered);
        $this->assertSame('Finance and accounting', app(FieldQuestions::class)->field($this->team));
    }

    public function test_own_industry_comes_first_then_everyday_general_questions_without_trade_guides_or_compliance(): void
    {
        $this->team->categories()->detach();
        $general = $this->ask($this->official, 'How do I find my first customers?', 'running-the-business');
        $this->ask($this->official, 'How do I start a business that mills maize?', 'running-the-business');
        $this->ask($this->official, 'What rules apply if I sell maize meal?', 'running-the-business')->topics()->attach(Topic::where('slug', 'legal-and-compliance')->value('id'));
        $newer = $this->ask($this->official, 'How do I deal with an angry customer?', 'running-the-business');

        $this->assertSame([$general->id, $newer->id], app(FieldQuestions::class)->for($this->team)->pluck('id')->all());

        $this->team->categories()->attach(BusinessCategory::where('slug', 'finance-and-accounting')->value('id'));
        $own = $this->ask($this->official, 'How much cash should a small business keep?', 'money-and-cash-flow');

        $this->assertSame([$own->id, $general->id, $newer->id], app(FieldQuestions::class)->for($this->team)->pluck('id')->all());
    }

    public function test_a_business_without_a_category_still_gets_the_general_topics(): void
    {
        $this->team->categories()->detach();
        $this->ask(User::factory()->create(), 'How do I run a weekly team meeting?', 'running-the-business');
        $this->ask(User::factory()->create(), 'How do I chase a late payer?', 'money-and-cash-flow');

        $this->assertSame(['How do I run a weekly team meeting?'], app(FieldQuestions::class)->for($this->team)->pluck('question')->all());
    }

    public function test_the_business_home_lists_them(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
        $q = $this->ask(User::factory()->create(), 'How much cash should a small business keep?', 'money-and-cash-flow');

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Questions in your field')
            ->assertSee('href="'.route('questions.view', ['qid' => $q->id]).'"', false)
            ->assertSee('What worked for Ledger Lane Accountants helps the next owner who asks.');
    }

    public function test_the_invitation_goes_once_to_owners_who_want_guidance_emails(): void
    {
        Mail::fake();
        $this->ask(User::factory()->create(), 'How much cash should a small business keep?', 'money-and-cash-flow');
        $quiet = User::factory()->create(['email_verified_at' => now(), 'journey_emails_off_at' => now()]);
        $other = Team::factory()->create(['user_id' => $quiet->id, 'personal_team' => false]);

        $this->artisan('community:invite-answers')->assertFailed();
        $this->artisan('community:invite-answers --all --dry-run')->expectsOutputToContain('Dry run: nothing was sent.')->assertSuccessful();
        Mail::assertNothingSent();

        $this->artisan('community:invite-answers', ['--code' => [strtolower($this->team->code), $other->code]])
            ->expectsOutputToContain($other->name.' ('.$other->code.'): skipped, the owner stopped guidance emails.')
            ->expectsOutputToContain('Sent 1 invitation.')->assertSuccessful();
        $this->artisan('community:invite-answers', ['--code' => [$this->team->code]])->expectsOutputToContain('skipped, already invited.')->assertSuccessful();

        Mail::assertSent(JourneyMail::class, 1);
        Mail::assertSent(JourneyMail::class, fn (JourneyMail $m) => $m->hasTo($this->owner->email)
            && $m->copy['subject'] === 'Your experience could help other business owners on InfoDot'
            && in_array('How much cash should a small business keep?', $m->copy['lines'], true)
            && $m->unsubscribeUrl !== null);
    }
}
