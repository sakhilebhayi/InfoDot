<?php

namespace Tests\Feature\CentralLogin;

use App\Models\DotPlatform;

/** What a chat shows when a platform's sign-in link is passed on: the platform's own picture, from a page that signs nobody in. */
class LinkPreviewTest extends CentralLoginTestCase
{
    private const PICTURE = '<meta property="og:image" content="https://central.infodot.co.za/images/share-central.png">';

    private const WHATSAPP = 'WhatsApp/2.23.20.0';

    private const PERSON = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148';

    private function as(string $agent): static
    {
        return $this->withHeader('User-Agent', $agent);
    }

    public function test_every_chat_gets_the_platforms_name_and_picture_and_no_way_in(): void
    {
        foreach ([
            self::WHATSAPP,
            'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
            'Twitterbot/1.0',
            'LinkedInBot/1.0 (compatible; Mozilla/5.0; +http://www.linkedin.com)',
            'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)',
            'TelegramBot (like TwitterBot)',
        ] as $agent) {
            $response = $this->as($agent)->get($this->authorizeUrl())->assertOk();
            $html = (string) $response->getContent();

            $this->assertSame(1, substr_count($html, 'property="og:image"'), $agent);
            $this->assertStringContainsString(self::PICTURE, $html, $agent);
            $this->assertStringContainsString('<meta property="og:title" content="Sign in · Dot.Central">', $html, $agent);
            $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html, $agent);
            $this->assertStringContainsString('noindex', $html, $agent);
            $this->assertStringNotContainsString('<form', $html, $agent);
            $this->assertStringNotContainsString('property="og:url"', $html, $agent);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $agent);
        }
    }

    public function test_it_gives_away_nothing_of_the_request_and_starts_no_sign_in(): void
    {
        $url = $this->authorizeUrl();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $response = $this->as(self::WHATSAPP)->get($url)->assertOk()->assertSessionMissing('sso.flows')->assertSessionMissing('sso.pending_authorize');

        foreach (['client_id', 'state', 'nonce', 'code_challenge', 'redirect_uri'] as $key) {
            $this->assertStringNotContainsString((string) $query[$key], (string) $response->getContent(), $key);
        }
    }

    public function test_a_link_to_create_an_account_says_so(): void
    {
        $this->as(self::WHATSAPP)->get($this->authorizeUrl(['prompt' => 'create']))->assertOk()
            ->assertSee('<meta property="og:title" content="Create your account · Dot.Central">', false);
    }

    public function test_people_still_go_to_sign_in_and_someone_signed_in_is_never_given_the_preview(): void
    {
        foreach ([self::PERSON, self::PERSON.' [FBAN/FBIOS;FBAV/450.0]', self::PERSON.' [LinkedInApp]', self::PERSON.' [Pinterest/iOS]'] as $agent) {
            $this->as($agent)->get($this->authorizeUrl())->assertRedirectContains('/login?f=');
        }

        $this->actingAs($this->newcomer());
        $this->assertStringNotContainsString('og:image', (string) $this->as(self::WHATSAPP)->get($this->authorizeUrl())->getContent());
    }

    public function test_a_bad_request_cannot_borrow_a_platforms_picture(): void
    {
        $this->as(self::WHATSAPP)->get($this->authorizeUrl(['client_id' => 'nobody']))->assertStatus(400)->assertDontSee('share-central.png', false);
        $this->as(self::WHATSAPP)->get($this->authorizeUrl(['redirect_uri' => 'https://evil.example/callback']))->assertDontSee('share-central.png', false);
    }

    public function test_a_platform_without_a_picture_carries_on_to_sign_in_and_shows_no_picture_there(): void
    {
        config(['share_pictures.central' => null]);

        $this->as(self::WHATSAPP)->get($this->authorizeUrl())->assertRedirectContains('/login?f=');
        $this->assertStringNotContainsString('og:image', (string) $this->get('/login?f='.$this->flowId($this->authorizeUrl()))->getContent());
    }

    public function test_every_listed_picture_belongs_to_a_registered_platform_and_names_it(): void
    {
        $listed = (array) config('share_pictures');
        $this->assertCount(24, $listed);

        foreach ($listed as $slug => $picture) {
            $name = config('ecosystem.platforms.'.$slug.'.name');
            $this->assertIsString($name, $slug);
            $this->assertStringStartsWith($name.': ', $picture['alt']);
        }

        $this->assertSame([], array_values(array_diff(array_keys((array) config('platform_branding')), array_keys($listed))));
        $this->assertTrue(DotPlatform::query()->where('slug', 'central')->exists());
    }
}
