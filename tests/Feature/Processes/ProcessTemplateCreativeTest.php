<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Support\Processes\CreativeIndustries;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\TemplateDrafts;

/**
 * Entertainment and creative industries library (owner brief, 2026-12-25), wave 1: the same checks as every batch, plus the two rules of
 * its own. Each process is placed in an industry, and none has a journey level, which would put it on every business's desk.
 */
class ProcessTemplateCreativeTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'industry_creative_';

    protected const STAGE = 'start';

    protected const SLUGS = [
        'starting-a-film-and-tv-production-company',
        'starting-a-video-production-business',
        'starting-a-post-production-and-editing-business',
        'starting-an-animation-and-visual-effects-studio',
        'starting-a-film-equipment-rental-business',
        'starting-a-screenwriting-business',
        'starting-an-independent-record-label',
        'starting-a-music-recording-studio',
        'earning-from-your-own-music',
        'starting-an-artist-management-and-booking-agency',
        'starting-a-dj-business',
        'starting-a-podcast-business',
        'starting-an-online-radio-station',
        'starting-an-advertising-or-creative-agency',
        'starting-an-outdoor-advertising-business',
        'starting-a-graphic-design-studio',
        'starting-an-event-management-company',
        'promoting-a-concert-or-festival',
        'starting-a-stage-sound-and-lighting-business',
        'starting-a-voice-over-business',
        'producing-a-theatre-show',
        'starting-a-content-creator-business',
        'starting-a-video-game-studio',
        'starting-a-fashion-label',
        'starting-a-book-publishing-business',
    ];

    public function test_every_creative_process_has_an_industry_and_no_journey_level(): void
    {
        foreach ((array) glob(database_path('processes/industry_creative_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        $map = CreativeIndustries::map();

        $this->assertEqualsCanonicalizing(ProcessTemplate::pluck('slug')->all(), array_keys($map['processes']));
        foreach (ProcessTemplate::all() as $template) {
            $this->assertSame(CreativeIndustries::AREA, $template->function, $template->slug);
            $this->assertArrayHasKey($map['processes'][$template->slug], $map['areas'], $template->slug);
            $this->assertNull($template->journey_level, $template->slug);
            $this->assertArrayNotHasKey($template->slug, ProcessShape::journeyLevelsBySlug());
        }
    }
}
