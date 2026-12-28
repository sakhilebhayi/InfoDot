<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Support\Processes\IndustryLibrary;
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
        'starting-a-casting-agency',
        'starting-a-film-location-services-business',
        'starting-an-independent-cinema-or-film-screening-business',
        'starting-a-subtitling-dubbing-and-audiobook-business',
        'starting-a-music-school-or-teaching-business',
        'starting-a-music-publishing-and-licensing-business',
        'starting-an-entertainment-merchandise-business',
        'starting-a-social-media-management-business',
        'starting-a-public-relations-agency',
        'starting-a-commercial-photography-business',
        'starting-a-brand-activation-and-experiential-marketing-business',
        'producing-exhibitions-and-trade-shows',
        'starting-an-event-ticketing-business',
        'starting-a-live-entertainment-venue-or-nightclub',
        'starting-a-stand-up-comedy-business',
        'starting-a-talent-and-modelling-agency',
        'starting-a-dance-or-performing-arts-school',
        'starting-an-influencer-marketing-and-creator-management-agency',
        'starting-an-online-publication-or-magazine',
        'starting-an-online-course-and-workshop-business',
        'starting-a-live-streaming-production-business',
        'starting-an-esports-events-and-player-management-business',
        'starting-a-gaming-lounge-or-vr-arcade',
        'starting-a-virtual-and-augmented-reality-studio',
        'producing-fashion-shows-and-pageants',
        'starting-a-makeup-hair-and-special-effects-business',
        'starting-a-costume-and-wardrobe-hire-business',
        'starting-a-cultural-heritage-and-art-experience-business',
        'making-documentaries-and-short-films',
        'starting-a-media-planning-and-buying-business',
        'starting-a-wedding-and-corporate-entertainment-business',
        'organising-sports-entertainment-events',
        'starting-a-game-testing-and-localisation-business',
        'starting-a-literary-agency',
    ];

    public function test_every_creative_process_has_an_industry_and_no_journey_level(): void
    {
        foreach ((array) glob(database_path('processes/industry_creative_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        $map = IndustryLibrary::map(IndustryLibrary::CREATIVE);

        $this->assertEqualsCanonicalizing(ProcessTemplate::pluck('slug')->all(), array_keys($map['processes']));
        foreach (ProcessTemplate::all() as $template) {
            $this->assertSame(IndustryLibrary::CREATIVE, $template->function, $template->slug);
            $this->assertArrayHasKey($map['processes'][$template->slug], $map['areas'], $template->slug);
            $this->assertNull($template->journey_level, $template->slug);
            $this->assertArrayNotHasKey($template->slug, ProcessShape::journeyLevelsBySlug());
        }
    }

    /**
     * POPIA section 69 (owner's go-ahead, 2026-12-28): selling by message or phone needs consent, also to a business, and a person may be
     * asked for it once. No step or guide may send people out to message strangers every week or to chase those who did not answer.
     */
    public function test_nothing_tells_a_business_to_message_people_who_did_not_agree(): void
    {
        $texts = [];
        foreach (glob(database_path('processes/'.self::BATCH.'*.php')) ?: [] as $file) {
            foreach (require $file as $slug => $process) {
                foreach ($process['steps'] as $step) {
                    $texts["{$slug}: {$step['title']}"] = $step['title'].' '.$step['instructions'];
                }
            }
        }
        foreach (glob(database_path('knowledge/creative/*.md')) ?: [] as $file) {
            $texts[basename($file)] = (string) file_get_contents($file);
        }
        $this->assertGreaterThan(500, count($texts));

        foreach ($texts as $where => $text) {
            $this->assertDoesNotMatchRegularExpression('/\bpersonal messages?\b|\b(send|contact|message|phone|telephone|email) (five|ten|twenty|thirty|forty)( \w+){0,3} (a|each|every) week\b|\bfollow up (once|twice|a week later|after a week)\b/i', str_replace('Follow up once, then leave it.', '', $this->withoutPressRule($text)), $where);
        }
    }

    /** Pitching news to a reporter is not marketing, and the public relations guide says so itself. */
    private function withoutPressRule(string $text): string
    {
        return str_contains($text, 'Pitching news to a reporter about their subject is not the same as marketing') ? str_replace("4. Follow up once.\n", '', $text) : $text;
    }
}
