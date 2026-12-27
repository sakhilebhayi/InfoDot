<?php

namespace Tests\Feature\Growth;

use App\Mail\DigestMail;
use App\Models\DigestEdition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The Business Growth Digest, D1 (owner brief 2026-12-15): editing, approval, the public archive, feeds and the test email. */
class DigestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email_verified_at' => now(), 'is_platform_admin' => true, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now()]);
    }

    private function edition(array $attrs = [], bool $complete = true): DigestEdition
    {
        $edition = DigestEdition::create($attrs + [
            'slug' => '2027-01-04-plan-the-week', 'theme' => 'week_ahead', 'title' => 'Plan the week', 'opening' => 'Is this week already full?',
            'send_at' => now()->addDay(), 'status' => DigestEdition::DRAFT,
        ]);
        if ($complete) {
            $edition->sections()->create(['kind' => 'main', 'heading' => 'Three things first', 'body' => "Start with cash.\n\nThen customers."]);
            $edition->sections()->create(['kind' => 'action', 'link_url' => '/business-processes/invoicing-and-following-up#steps', 'link_label' => 'Read the invoicing process']);
        }

        return $edition;
    }

    public function test_only_platform_administrators_reach_the_editor(): void
    {
        $edition = $this->edition();
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get(route('admin.growth', 'digest'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.growth', 'digest'))->assertOk()->assertSee('Plan the week')->assertSee('Draft');
        $this->actingAs($this->admin)->get(route('admin.growth.digest.edit', $edition))->assertOk()->assertSee('Is this week already full?', false);
    }

    public function test_an_edition_is_started_saved_and_links_stay_on_infodot(): void
    {
        $this->actingAs($this->admin)->post(route('admin.growth.digest.store'), ['theme' => 'knowledge', 'date' => now()->addDays(2)->toDateString(), 'title' => 'Get paid on time'])
            ->assertRedirect();
        $edition = DigestEdition::firstOrFail();
        $this->assertSame('07:00', $edition->send_at->timezone(config('app.display_timezone'))->format('H:i'));

        $form = ['theme' => 'knowledge', 'title' => 'Get paid on time', 'opening' => 'A customer is late again.', 'date' => now()->addDays(2)->toDateString(), 'time' => '08:30',
            'sections' => ['main' => ['heading' => 'Send the invoice the same day', 'body' => 'It works.'], 'useful' => ['link_url' => 'https://example.com/scam']]];
        $this->actingAs($this->admin)->from(route('admin.growth.digest.edit', $edition))->post(route('admin.growth.digest.update', $edition), $form)
            ->assertSessionHasErrors('sections.useful.link_url');

        $form['sections']['useful'] = ['link_url' => 'https://tasks.infodot.co.za/', 'link_label' => 'Open Dot.Tasks', 'source_url' => 'https://www.seda.org.za/', 'source_name' => 'SEDA'];
        $form['sections']['action'] = ['link_url' => '/questions', 'link_label' => 'Browse answers'];
        $this->actingAs($this->admin)->post(route('admin.growth.digest.update', $edition), $form)->assertRedirect(route('admin.growth.digest.edit', $edition));

        $edition->refresh()->load('sections');
        $this->assertSame('08:30', $edition->send_at->timezone(config('app.display_timezone'))->format('H:i'));
        $this->assertSame(['action', 'main', 'useful'], $edition->sections->pluck('kind')->sort()->values()->all());
        $this->assertNull($edition->section('happening'));
    }

    public function test_approval_needs_the_essentials_and_a_change_sends_it_back(): void
    {
        $bare = $this->edition(['slug' => 'bare', 'opening' => null], complete: false);
        $this->actingAs($this->admin)->post(route('admin.growth.digest.approve', $bare))
            ->assertSessionHasErrors(['approve' => 'Add the opening, the main story and the take-action link before approving.']);

        $edition = $this->edition();
        $this->actingAs($this->admin)->post(route('admin.growth.digest.approve', $edition))->assertRedirect();
        $this->assertSame('approved', $edition->refresh()->state());
        $this->assertSame($this->admin->id, $edition->approved_by);

        $this->actingAs($this->admin)->post(route('admin.growth.digest.update', $edition), ['theme' => 'week_ahead', 'title' => 'Plan the week better',
            'opening' => 'x', 'date' => now()->addDays(3)->toDateString(), 'time' => '07:00'])->assertRedirect();
        $this->assertSame('draft', $edition->refresh()->state());
    }

    public function test_only_published_editions_are_public_and_in_the_feeds(): void
    {
        $draft = $this->edition(['slug' => 'draft-one', 'title' => 'Still a draft']);
        $waiting = $this->edition(['slug' => 'waiting', 'title' => 'Approved for tomorrow', 'status' => DigestEdition::APPROVED]);
        $skipped = $this->edition(['slug' => 'skipped', 'title' => 'Never approved', 'send_at' => now()->subDay()]);
        $published = $this->edition(['slug' => 'published', 'title' => 'Published yesterday', 'status' => DigestEdition::APPROVED, 'send_at' => now()->subDay()]);

        $this->get(route('digest.index'))->assertOk()->assertSee('Published yesterday')->assertDontSee('Still a draft')->assertDontSee('Approved for tomorrow')->assertDontSee('Never approved');
        $this->get(route('digest.show', $published))->assertOk()->assertSee('Three things first')->assertSee('Then customers.')
            ->assertSee('utm_source=digest&amp;utm_medium=web&amp;utm_campaign=published#steps', false);
        foreach ([$draft, $waiting, $skipped] as $hidden) {
            $this->get(route('digest.show', $hidden))->assertNotFound();
        }
        $this->assertSame('skipped', $skipped->state());

        $feed = $this->get(route('digest.feed'))->assertOk()->assertHeader('Content-Type', 'application/atom+xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<title>Published yesterday</title>', $feed);
        $this->assertStringNotContainsString('Approved for tomorrow', $feed);
        $this->assertNotFalse(simplexml_load_string($feed));
        $this->get(route('digest.feed.theme', 'week_ahead'))->assertOk()->assertSee('Published yesterday');
        $this->get(route('digest.feed.theme', 'knowledge'))->assertOk()->assertDontSee('Published yesterday');
        $this->get('/digest/feed/nothing')->assertNotFound();
    }

    public function test_a_published_edition_cannot_be_changed_and_a_preview_is_not_indexed(): void
    {
        $published = $this->edition(['status' => DigestEdition::APPROVED, 'send_at' => now()->subHour()]);
        $this->actingAs($this->admin)->post(route('admin.growth.digest.update', $published), ['theme' => 'week_ahead', 'title' => 'x', 'date' => now()->toDateString(), 'time' => '07:00'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.growth.digest.delete', $published))->assertForbidden();

        $draft = $this->edition(['slug' => 'draft-two']);
        $this->actingAs($this->admin)->get(route('admin.growth.digest.preview', $draft))->assertOk()->assertSee('Not approved yet')->assertSee('noindex', false);
    }

    public function test_the_test_email_goes_to_the_editor_only_from_the_digest_address(): void
    {
        Mail::fake();
        $edition = $this->edition();
        $this->actingAs($this->admin)->post(route('admin.growth.digest.test', $edition))->assertRedirect();

        Mail::assertSent(DigestMail::class, 1);
        Mail::assertSent(DigestMail::class, fn (DigestMail $m) => $m->hasTo($this->admin->email) && $m->test
            && $m->envelope()->from->address === 'digest@infodot.co.za' && $m->envelope()->subject === '[Test] Plan the week');

        $html = (new DigestMail($edition->load('sections'), $this->admin, test: true))->render();
        $this->assertStringContainsString('Three things first', $html);
        $this->assertStringContainsString('A test sent to you only', $html);
        $this->assertStringContainsString('utm_medium=email', $html);
    }
}
