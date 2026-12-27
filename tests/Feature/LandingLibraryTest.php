<?php

namespace Tests\Feature;

use App\Models\Solutions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\ShowsTheOfficeHomepage;
use Tests\TestCase;

/** R-10/R-24: the landing page shows the REAL researched library — rows from the database, or nothing at all. */
class LandingLibraryTest extends TestCase
{
    use RefreshDatabase;
    use ShowsTheOfficeHomepage;

    public function test_without_library_entries_the_section_does_not_render(): void
    {
        $this->get('/')->assertOk()->assertDontSee('From the library')->assertDontSee('Reading one asks you to sign in first');
    }

    public function test_the_landing_page_shows_real_library_entries_with_their_references(): void
    {
        $dir = storage_path('framework/testing/landing-lib-'.uniqid());
        File::makeDirectory($dir, 0755, true);
        File::put($dir.'/cash-basics.md', <<<'MD'
---
key: cash-basics
title: Keep cash under control from week one
topics: Money and cash flow
tags: cash, control
duration: 2
duration_type: weeks
evidence: Industry-recognised best practice from official sources.
---
A short summary of the method.

## Step one: Open the books
Write down what came in and what went out, every week.

## Sources and further reading
Cash guidance: Example Publisher: https://example.org/cash (1 January 2026).
Last reviewed: 2026-10-31.
MD);

        $this->artisan('knowledge:seed', ['--dir' => $dir])->assertExitCode(0);
        File::deleteDirectory($dir);

        $entry = Solutions::withoutGlobalScopes()->where('seed_key', 'cash-basics')->firstOrFail();

        // Owner, 2026-12-11: the library's newest entries are the examples under the questions point of "How InfoDot works".
        $this->get('/')->assertOk()
            ->assertSee('From the library')
            ->assertSee('Keep cash under control from week one')
            ->assertSee(route('solutions.view', $entry->id))
            // R-72 (F-05): a visitor is told before following a link that reading asks them to sign in.
            ->assertSee('Reading one asks you to sign in first');
    }

    public function test_a_long_library_title_is_shortened_at_its_colon_and_a_member_is_not_told_to_sign_in(): void
    {
        $dir = storage_path('framework/testing/landing-title-'.uniqid());
        File::makeDirectory($dir, 0755, true);
        File::put($dir.'/hand-over.md', <<<'MD'
---
key: hand-over
title: Handing over a job: what to write down so someone else can finish it
topics: Operations
tags: hand-over
duration: 1
duration_type: weeks
evidence: Industry-recognised best practice from official sources.
---
A short summary of the method.

## Step 1: List what only you know
Note the contacts, the dates and the places.

## Sources and further reading
Hand-over guidance: Example Publisher: https://example.org/handover (1 January 2026).
Last reviewed: 2026-10-31.
MD);

        $this->artisan('knowledge:seed', ['--dir' => $dir])->assertExitCode(0);
        File::deleteDirectory($dir);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('>Handing over a job</a>', $html);
        $this->assertStringNotContainsString('what to write down so someone else can finish it', $html);

        $signedIn = $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get('/')->getContent();
        $this->assertStringContainsString('>Handing over a job</a>', $signedIn);
        $this->assertStringNotContainsString('Reading one asks you to sign in first', $signedIn);
    }
}
