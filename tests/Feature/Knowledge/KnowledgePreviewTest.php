<?php

namespace Tests\Feature\Knowledge;

use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\User;
use App\Services\Demo\DemoRegistry;
use App\Support\KnowledgePreview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Reading a question or a solution needs an account; finding one does not. A signed-out visitor who follows a link to
 * something shared with everyone gets a preview (the title and the few words a search result shows) and the way in:
 * never the steps, the answers, the comments or the files. A company's own item, a hidden or withdrawn one and a number
 * that does not exist all send a signed-out visitor to sign in, exactly as before.
 */
class KnowledgePreviewTest extends TestCase
{
    use RefreshDatabase;

    private const LONG = 'A written quote stops arguments later. List the call-out fee, the materials and the labour separately, and say how long the price holds. THE-PART-ONLY-MEMBERS-READ comes after the first hundred and fifty characters.';

    private User $author;

    private Solutions $solution;

    private Questions $question;

    private Solutions $privateSolution;

    private Questions $privateQuestion;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->author = User::factory()->withPersonalTeam()->create(['name' => 'Nomsa Khumalo']);
        $this->solution = $this->solution('public', 'Quote a geyser replacement', self::LONG);
        $this->privateSolution = $this->solution('company', 'Our internal price list', 'Margins by customer.');
        $this->question = $this->question('public', 'How do I price a call-out fee?', self::LONG);
        $this->privateQuestion = $this->question('company', 'Who approves overtime here?', 'Asking for the workshop.');

        Steps::forceCreate(['solution_id' => $this->solution->id, 'user_id' => $this->author->id, 'solution_heading' => 'STEP-HEADING-ONE', 'solution_body' => 'STEP-BODY-ONE']);
        Steps::forceCreate(['solution_id' => $this->solution->id, 'user_id' => $this->author->id, 'solution_heading' => 'STEP-HEADING-TWO', 'solution_body' => 'STEP-BODY-TWO']);
    }

    private function solution(string $visibility, string $title, string $description): Solutions
    {
        return Solutions::withoutSyncingToSearch(fn () => Solutions::create([
            'user_id' => $this->author->id, 'team_id' => $this->author->current_team_id, 'visibility' => $visibility,
            'solution_title' => $title, 'solution_description' => $description, 'tags' => 'quotes, plumbing',
        ]));
    }

    private function question(string $visibility, string $title, string $description): Questions
    {
        return Questions::withoutSyncingToSearch(function () use ($visibility, $title, $description) {
            $question = new Questions;
            $question->forceFill([
                'user_id' => $this->author->id, 'team_id' => $this->author->current_team_id, 'visibility' => $visibility,
                'question' => $title, 'description' => $description,
            ])->save();

            return $question;
        });
    }

    private function comment(Model $on, string $body): Comment
    {
        $comment = new Comment(['body' => $body]);
        $comment->user()->associate(User::factory()->withPersonalTeam()->create(['name' => 'Sipho Dube']));
        $on->comments()->save($comment);

        return $comment;
    }

    private function fileOn(Model $owner): Attachment
    {
        $path = 'attachments/test/'.Str::random(12).'.jpg';
        Storage::disk('local')->put($path, 'file body');

        $attachment = new Attachment;
        $attachment->forceFill([
            'user_id' => $this->author->id, 'attachable_type' => $owner->getMorphClass(), 'attachable_id' => $owner->getKey(),
            'kind' => Attachment::IMAGE, 'path' => $path, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => 9,
        ])->save();

        return $attachment;
    }

    private function solutionPage(Solutions $solution): string
    {
        return route('solutions.view', ['id' => $solution->id]);
    }

    private function questionPage(Questions $question): string
    {
        return route('questions.view', ['qid' => $question->id]);
    }

    public function test_a_visitor_meets_a_preview_of_a_public_solution_and_none_of_its_content(): void
    {
        $this->comment($this->solution, 'COMMENT-ONLY-MEMBERS-READ');
        $url = $this->solutionPage($this->solution);
        $excerpt = KnowledgePreview::excerpt(self::LONG);

        $this->get($url)->assertOk()
            ->assertViewIs('knowledge.preview')
            ->assertSee('Quote a geyser replacement')
            ->assertSee($excerpt)
            ->assertSee('Written by Nomsa Khumalo')
            ->assertSee('Sign in to read the full solution')
            ->assertSee('This solution has 2 steps.')
            // Owner, 2026-12-12: the preview does not talk about price.
            ->assertDontSee('free for now')
            ->assertDontSee('Creating an account is free.')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('https://wa.me/?text='.rawurlencode('Quote a geyser replacement: '.$url), false)
            ->assertSee('<title>Quote a geyser replacement · InfoDot</title>', false)
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertSee('<meta name="description" content="'.e($excerpt).'">', false)
            ->assertSee('<meta property="og:title" content="Quote a geyser replacement">', false)
            ->assertDontSee('noindex', false)
            // Nothing past the excerpt: not the rest of the text, the steps, the comments or who wrote them.
            ->assertDontSee('THE-PART-ONLY-MEMBERS-READ')
            ->assertDontSee('STEP-HEADING-ONE')
            ->assertDontSee('STEP-BODY-TWO')
            ->assertDontSee('COMMENT-ONLY-MEMBERS-READ')
            ->assertDontSee('Sipho Dube')
            ->assertDontSeeLivewire('comments')
            ->assertDontSeeLivewire('solution-confirmations')
            // Nothing in the page's own navigation leads to a place behind sign-in.
            ->assertSee('Browse public answers')
            ->assertDontSee('href="'.route('questions').'"', false)
            ->assertDontSee('href="'.route('solutions').'"', false)
            ->assertDontSee('href="'.route('library').'"', false);
    }

    public function test_a_visitor_meets_a_preview_of_a_public_question_and_none_of_its_answers(): void
    {
        $this->comment($this->question, 'REPLY-ONLY-MEMBERS-READ');
        $url = $this->questionPage($this->question);

        $this->get($url)->assertOk()
            ->assertViewIs('knowledge.preview')
            ->assertSee('How do I price a call-out fee?')
            ->assertSee(KnowledgePreview::excerpt(self::LONG))
            ->assertSee('Asked by Nomsa Khumalo')
            ->assertSee('Sign in to read the question and its answers')
            ->assertSee('This question has 1 reply.')
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertDontSee('THE-PART-ONLY-MEMBERS-READ')
            ->assertDontSee('REPLY-ONLY-MEMBERS-READ')
            ->assertDontSee('Sipho Dube')
            ->assertDontSeeLivewire('answers')
            ->assertDontSeeLivewire('comments')
            ->assertSee('Browse public answers')
            ->assertDontSee('href="'.route('questions').'"', false)
            ->assertDontSee('href="'.route('library').'"', false);
    }

    public function test_signing_in_from_a_preview_lands_on_the_page_the_person_came_to_read(): void
    {
        $this->get($this->solutionPage($this->solution))->assertOk()
            ->assertSessionHas('url.intended', $this->solutionPage($this->solution));
    }

    public function test_what_is_not_shared_with_everyone_sends_a_visitor_to_sign_in(): void
    {
        $this->get($this->solutionPage($this->privateSolution))->assertRedirect(route('login'));
        $this->get($this->questionPage($this->privateQuestion))->assertRedirect(route('login'));
        $this->get('/solution/view/999999')->assertRedirect(route('login'));
        $this->get('/question/view/999999')->assertRedirect(route('login'));
        $this->get('/solution/view/not-a-number')->assertNotFound();
        $this->get('/question/view/not-a-number')->assertNotFound();

        foreach (['hidden_at', 'withdrawn_at'] as $state) {
            $this->solution->forceFill(['hidden_at' => null, 'withdrawn_at' => null, $state => now()])->saveQuietly();
            $this->question->forceFill(['hidden_at' => null, 'withdrawn_at' => null, $state => now()])->saveQuietly();

            $this->get($this->solutionPage($this->solution))->assertRedirect(route('login'));
            $this->get($this->questionPage($this->question))->assertRedirect(route('login'));
        }
    }

    public function test_a_signed_in_reader_gets_the_full_page_and_the_old_rules(): void
    {
        $reader = User::factory()->withPersonalTeam()->create();

        $this->actingAs($reader)->get($this->solutionPage($this->solution))->assertOk()
            ->assertViewIs('solutions.view')
            ->assertSee('THE-PART-ONLY-MEMBERS-READ')
            ->assertSee('STEP-HEADING-ONE')
            ->assertSeeLivewire('comments')
            ->assertSee('Pass it on')
            ->assertSee('They will need an account to read it in full.');
        $this->actingAs($reader)->get($this->questionPage($this->question))->assertOk()
            ->assertViewIs('questions.view')
            ->assertSee('THE-PART-ONLY-MEMBERS-READ')
            ->assertSeeLivewire('answers')
            ->assertSee('Pass it on');

        // Another company's own item, and a number that does not exist, are still a plain 404.
        $this->actingAs($reader)->get($this->solutionPage($this->privateSolution))->assertNotFound();
        $this->actingAs($reader)->get($this->questionPage($this->privateQuestion))->assertNotFound();
        $this->actingAs($reader)->get('/solution/view/999999')->assertNotFound();
        $this->actingAs($reader)->get('/question/view/999999')->assertNotFound();

        // The author's own company item: readable, and nothing to pass on.
        $this->actingAs($this->author)->get($this->solutionPage($this->privateSolution))->assertOk()->assertDontSee('Pass it on');
        $this->actingAs($this->author)->get($this->questionPage($this->privateQuestion))->assertOk()->assertDontSee('Pass it on');

        // Both pages sat behind "verified", and still do.
        $unverified = User::factory()->withPersonalTeam()->create(['email_verified_at' => null]);
        $this->actingAs($unverified)->get($this->solutionPage($this->solution))->assertRedirect(route('verification.notice'));
        $this->actingAs($unverified)->get($this->questionPage($this->question))->assertRedirect(route('verification.notice'));
    }

    public function test_files_stay_behind_sign_in(): void
    {
        $onSolution = $this->fileOn($this->solution);
        $onStep = $this->fileOn($this->solution->steps()->first());
        $onQuestion = $this->fileOn($this->question);

        foreach ([$onSolution, $onStep, $onQuestion] as $file) {
            $this->get(route('attachments.show', $file))->assertRedirect(route('login'));
        }

        $this->actingAs(User::factory()->withPersonalTeam()->create())->get(route('attachments.show', $onSolution))->assertOk();
    }

    public function test_the_sitemap_lists_only_what_is_shared_with_everyone_whoever_asks_first(): void
    {
        $hidden = $this->solution('public', 'Hidden by a moderator', 'x');
        $hidden->forceFill(['hidden_at' => now()])->saveQuietly();

        // The author asks first: their own private and hidden items must not be cached into everybody's sitemap.
        Cache::forget('sitemap.xml');
        $xml = $this->actingAs($this->author)->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>'.$this->solutionPage($this->solution).'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.$this->questionPage($this->question).'</loc>', $xml);
        $this->assertStringNotContainsString('<loc>'.$this->solutionPage($this->privateSolution).'</loc>', $xml);
        $this->assertStringNotContainsString('<loc>'.$this->questionPage($this->privateQuestion).'</loc>', $xml);
        $this->assertStringNotContainsString('<loc>'.$this->solutionPage($hidden).'</loc>', $xml);
    }

    public function test_a_preview_never_shows_more_than_half_of_the_text(): void
    {
        // Long text: what a search result shows, and no more.
        $long = str_repeat('Measure twice and cut once. ', 20);
        $this->assertSame(Str::limit(trim($long), KnowledgePreview::EXCERPT), KnowledgePreview::excerpt($long));

        // Shorter text: half of it, so the rest is still behind sign-in.
        $short = $this->solution('public', 'Bleed a radiator', 'Open the valve a quarter turn until water comes, SECOND-HALF-STAYS-BEHIND-SIGN-IN then close it.');
        $this->get($this->solutionPage($short))->assertOk()
            ->assertSee('Open the valve a quarter turn until water comes')
            ->assertDontSee('SECOND-HALF-STAYS-BEHIND-SIGN-IN')
            ->assertDontSee('then close it');

        // Too short for half of it to say anything: the title stands alone, in the page and in what a search engine is given.
        $tiny = $this->question('public', 'Is VAT charged on a deposit?', 'ONLY-MEMBERS-READ-THIS');
        $this->get($this->questionPage($tiny))->assertOk()
            ->assertSee('Is VAT charged on a deposit?')
            ->assertDontSee('ONLY-MEMBERS')
            ->assertDontSee('ix-statement', false)
            ->assertSee('<meta name="description" content="Is VAT charged on a deposit?">', false);
    }

    public function test_a_demonstration_item_can_be_found_but_is_passed_on_only_inside_infodot(): void
    {
        $demo = app(DemoRegistry::class)->recording(fn () => $this->solution('public', 'A demonstration solution', self::LONG));
        $url = $this->solutionPage($demo);
        $this->assertTrue(app(DemoRegistry::class)->has($demo));

        // A visitor or search engine: the preview like any other, and nothing to send.
        $this->get($url)->assertOk()
            ->assertViewIs('knowledge.preview')
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertDontSee('noindex', false)
            ->assertDontSee('Pass it on')
            ->assertDontSee('wa.me', false);

        Cache::forget('sitemap.xml');
        $this->assertStringContainsString('<loc>'.$url.'</loc>', $this->get('/sitemap.xml')->assertOk()->getContent());

        // A member: the link to give another member, and no message to the outside.
        $this->actingAs(User::factory()->withPersonalTeam()->create())->get($url)->assertOk()
            ->assertSee('Pass it on inside InfoDot')
            ->assertSee('Send the link to another member')
            ->assertSee('data-copy-from="share-link"', false)
            ->assertDontSee('wa.me', false);

        // What is not a demonstration still goes out on WhatsApp.
        $this->get($this->solutionPage($this->solution))->assertOk()
            ->assertSee('Pass it on')
            ->assertDontSee('Pass it on inside InfoDot')
            ->assertSee('wa.me', false);
    }

    public function test_search_engines_are_allowed_on_the_previews_and_nowhere_new(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString("Allow: /solution/view/\n", $robots);
        $this->assertStringContainsString("Allow: /question/view/\n", $robots);
        $this->assertStringContainsString("Disallow: /solution/\n", $robots);
        $this->assertStringContainsString("Disallow: /question/\n", $robots);
        $this->assertStringContainsString('Disallow: /attachments/', $robots);
        $this->assertStringContainsString('Disallow: /solution-results', $robots);
    }
}
