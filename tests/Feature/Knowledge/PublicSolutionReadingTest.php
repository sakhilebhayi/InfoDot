<?php

namespace Tests\Feature\Knowledge;

use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A solution its author shared with everyone can be read without signing in: the solution, its steps and its files, and
 * nothing that takes part (comments, confirmations, improvements, reports). Everything else is as it was: a company's own
 * solution, a hidden or withdrawn one and a number that does not exist all send a signed-out visitor to sign in.
 */
class PublicSolutionReadingTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private Solutions $public;

    private Solutions $private;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->author = User::factory()->withPersonalTeam()->create(['name' => 'Nomsa Khumalo']);
        $this->public = $this->solution('public', 'Quote a geyser replacement', "List the call-out fee, the materials and the labour.\nAsk for a deposit.");
        $this->private = $this->solution('company', 'Our internal price list', 'Margins by customer.');

        Steps::forceCreate(['solution_id' => $this->public->id, 'user_id' => $this->author->id, 'solution_heading' => 'Measure the job', 'solution_body' => 'Check the size of the old geyser.']);
    }

    private function solution(string $visibility, string $title, string $description): Solutions
    {
        return Solutions::withoutSyncingToSearch(fn () => Solutions::create([
            'user_id' => $this->author->id, 'team_id' => $this->author->current_team_id, 'visibility' => $visibility,
            'solution_title' => $title, 'solution_description' => $description, 'tags' => 'quotes, plumbing',
        ]));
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

    private function page(Solutions $solution): string
    {
        return route('solutions.view', ['id' => $solution->id]);
    }

    public function test_a_visitor_reads_a_public_solution_in_full_and_is_shown_the_way_in(): void
    {
        $url = $this->page($this->public);

        $this->get($url)->assertOk()
            ->assertSee('Quote a geyser replacement')
            ->assertSee('List the call-out fee, the materials and the labour.')
            ->assertSee('Measure the job')
            ->assertSee('Check the size of the old geyser.')
            ->assertSee('Nomsa Khumalo')
            ->assertSee('Tried it?')
            ->assertSee('Creating an account is free.')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('Pass it on')
            ->assertSee('https://wa.me/?text='.rawurlencode('Quote a geyser replacement: '.$url), false)
            ->assertSee('<title>Quote a geyser replacement · InfoDot</title>', false)
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertSee('<meta name="description" content="List the call-out fee, the materials and the labour. Ask for a deposit.">', false)
            ->assertSee('<meta property="og:title" content="Quote a geyser replacement">', false)
            ->assertDontSee('noindex', false);
    }

    public function test_a_visitor_is_given_nothing_that_takes_part(): void
    {
        $comment = new Comment(['body' => 'This saved me a week, thank you.']);
        $comment->user()->associate(User::factory()->withPersonalTeam()->create(['name' => 'Sipho Dube']));
        $this->public->comments()->save($comment);

        $this->get($this->page($this->public))->assertOk()
            ->assertDontSee('This saved me a week')
            ->assertDontSee('Sipho Dube')
            ->assertDontSeeLivewire('comments')
            ->assertDontSeeLivewire('solution-confirmations')
            ->assertDontSeeLivewire('solution-improvements')
            ->assertDontSeeLivewire('report-content')
            ->assertDontSeeLivewire('verify-solution')
            ->assertDontSeeLivewire('hidden-notice')
            ->assertDontSee('Write another solution')
            ->assertDontSee('Save for later')
            ->assertDontSee(route('solutions.topics', ['id' => $this->public->id]), false)
            // Nothing in the page's own navigation leads to a place behind sign-in.
            ->assertSee('Browse public answers')
            ->assertDontSee('href="'.route('questions').'"', false)
            ->assertDontSee('href="'.route('library').'"', false)
            ->assertDontSee('href="'.route('solutions').'"', false);

        // The same page for someone signed in still has all of it.
        $this->actingAs(User::factory()->withPersonalTeam()->create())->get($this->page($this->public))->assertOk()
            ->assertSee('This saved me a week')
            ->assertSeeLivewire('comments')
            ->assertSee('Write another solution')
            ->assertSee('Save for later')
            ->assertDontSee('Tried it?');
    }

    public function test_what_is_not_shared_with_everyone_still_sends_a_visitor_to_sign_in(): void
    {
        $this->get($this->page($this->private))->assertRedirect(route('login'));
        $this->get('/solution/view/999999')->assertRedirect(route('login'));
        $this->get('/solution/view/not-a-number')->assertNotFound();

        $this->public->forceFill(['hidden_at' => now()])->saveQuietly();
        $this->get($this->page($this->public))->assertRedirect(route('login'));

        $this->public->forceFill(['hidden_at' => null, 'withdrawn_at' => now()])->saveQuietly();
        $this->get($this->page($this->public))->assertRedirect(route('login'));
    }

    public function test_signed_in_people_are_treated_as_before(): void
    {
        $outsider = User::factory()->withPersonalTeam()->create();
        $this->actingAs($outsider)->get($this->page($this->private))->assertNotFound();
        $this->actingAs($outsider)->get('/solution/view/999999')->assertNotFound();
        $this->actingAs($this->author)->get($this->page($this->private))->assertOk()->assertSee('noindex', false)->assertDontSee('Pass it on');

        $unverified = User::factory()->withPersonalTeam()->create(['email_verified_at' => null]);
        $this->actingAs($unverified)->get($this->page($this->public))->assertRedirect(route('verification.notice'));
    }

    public function test_a_visitor_can_open_the_files_of_a_public_solution_and_no_others(): void
    {
        $onSolution = $this->fileOn($this->public);
        $onStep = $this->fileOn($this->public->steps()->first());
        $onPrivate = $this->fileOn($this->private);
        $comment = new Comment(['body' => 'With a photo.']);
        $comment->user()->associate($this->author);
        $this->public->comments()->save($comment);
        $onComment = $this->fileOn($comment);

        $this->get(route('attachments.show', $onSolution))->assertOk();
        $this->get(route('attachments.show', $onStep))->assertOk();
        $this->get(route('attachments.show', $onPrivate))->assertRedirect(route('login'));
        $this->get(route('attachments.show', $onComment))->assertRedirect(route('login'));

        $this->public->forceFill(['hidden_at' => now()])->saveQuietly();
        $this->get(route('attachments.show', $onSolution))->assertRedirect(route('login'));
        $this->get(route('attachments.show', $onStep))->assertRedirect(route('login'));
    }

    public function test_the_sitemap_lists_public_solutions_only_whoever_asks_first(): void
    {
        $hidden = $this->solution('public', 'Hidden by a moderator', 'x');
        $hidden->forceFill(['hidden_at' => now()])->saveQuietly();

        // The author asks first: their own private and hidden solutions must not be cached into everybody's sitemap.
        Cache::forget('sitemap.xml');
        $xml = $this->actingAs($this->author)->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>'.$this->page($this->public).'</loc>', $xml);
        $this->assertStringNotContainsString('<loc>'.$this->page($this->private).'</loc>', $xml);
        $this->assertStringNotContainsString('<loc>'.$this->page($hidden).'</loc>', $xml);
    }

    public function test_search_engines_are_allowed_on_solution_pages_and_nowhere_new(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString("Disallow: /solution/\n", $robots);
        $this->assertStringContainsString("Allow: /solution/view/\n", $robots);
        $this->assertStringContainsString('Disallow: /question/', $robots);
        $this->assertStringContainsString('Disallow: /attachments/', $robots);
    }
}
