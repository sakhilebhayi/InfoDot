<?php

namespace Tests\Unit\Capture;

use App\Support\Capture\SocialProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Data capture: a social profile typed as a username or a link is read into that platform's profile link, or the person is asked. */
class SocialProfileTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function read(): array
    {
        return [
            'instagram @handle' => ['instagram', '@mybusiness', 'https://www.instagram.com/mybusiness/'],
            'instagram handle' => ['instagram', 'mybusiness', 'https://www.instagram.com/mybusiness/'],
            'instagram handle with a dot' => ['instagram', 'my.business', 'https://www.instagram.com/my.business/'],
            'instagram named in the box' => ['instagram', 'Instagram: @mybusiness', 'https://www.instagram.com/mybusiness/'],
            'instagram named without a colon' => ['instagram', 'instagram mybusiness', 'https://www.instagram.com/mybusiness/'],
            'instagram bare link' => ['instagram', 'instagram.com/mybusiness', 'https://www.instagram.com/mybusiness/'],
            'instagram www link' => ['instagram', 'www.instagram.com/mybusiness/', 'https://www.instagram.com/mybusiness/'],
            'instagram link with tracking' => ['instagram', 'https://www.instagram.com/mybusiness/?igshid=abc123&utm_source=qr', 'https://www.instagram.com/mybusiness/'],
            'instagram surrounding space' => ['instagram', "  @mybusiness \u{200B}", 'https://www.instagram.com/mybusiness/'],
            'x @handle' => ['x', '@mybusiness', 'https://x.com/mybusiness'],
            'x old twitter link' => ['x', 'https://twitter.com/mybusiness?s=20', 'https://x.com/mybusiness'],
            'x mobile link' => ['x', 'mobile.twitter.com/my_business', 'https://x.com/my_business'],
            'facebook handle' => ['facebook', 'mybusiness', 'https://www.facebook.com/mybusiness'],
            'facebook link' => ['facebook', 'https://m.facebook.com/My-Business-104', 'https://www.facebook.com/My-Business-104'],
            'facebook short host' => ['facebook', 'fb.com/mybusiness', 'https://www.facebook.com/mybusiness'],
            'facebook numbered page' => ['facebook', 'https://www.facebook.com/profile.php?id=100064&ref=share', 'https://www.facebook.com/profile.php?id=100064'],
            'facebook older page link' => ['facebook', 'facebook.com/pages/My-Business/1234567', 'https://www.facebook.com/pages/My-Business/1234567'],
            'youtube handle' => ['youtube', 'mybusiness', 'https://www.youtube.com/@mybusiness'],
            'youtube @handle link' => ['youtube', 'youtube.com/@mybusiness/videos', 'https://www.youtube.com/@mybusiness'],
            'youtube channel link' => ['youtube', 'https://www.youtube.com/channel/UCabc_123-x', 'https://www.youtube.com/channel/UCabc_123-x'],
            'linkedin company link' => ['linkedin', 'linkedin.com/company/my-business', 'https://www.linkedin.com/company/my-business/'],
            'linkedin country site' => ['linkedin', 'https://za.linkedin.com/company/my-business/about/?trk=x', 'https://www.linkedin.com/company/my-business/'],
            'linkedin person link' => ['linkedin', 'https://www.linkedin.com/in/thandi-m/', 'https://www.linkedin.com/in/thandi-m/'],
        ];
    }

    #[DataProvider('read')]
    public function test_what_people_type_is_read_into_the_profile_link(string $platform, string $typed, string $stored): void
    {
        $result = SocialProfile::resolve($platform, $typed);

        $this->assertTrue($result->ok(), (string) $result->message);
        $this->assertSame($stored, $result->value);
        $this->assertStringNotContainsString('https://', (string) $result->shown);
    }

    /** @return array<string, array{string, string, string}> */
    public static function asked(): array
    {
        return [
            'a link for another platform' => ['instagram', 'https://www.facebook.com/mybusiness', 'That is a Facebook link'],
            'a link to somewhere else' => ['instagram', 'https://mybusiness.co.za/instagram', 'That link is not on Instagram'],
            'a post, not a profile' => ['instagram', 'https://www.instagram.com/p/Cabc123/', 'not your profile'],
            'the home page' => ['instagram', 'instagram.com', 'home page'],
            'two words' => ['instagram', 'my business', 'without spaces'],
            'a username that cannot exist' => ['x', 'this_username_is_far_too_long', 'does not look like a username on X'],
            'a linkedin name alone' => ['linkedin', 'my-business', 'could be a company page or a person'],
            'a linkedin feed link' => ['linkedin', 'https://www.linkedin.com/feed/', 'not your profile'],
            'a youtube video' => ['youtube', 'https://youtu.be/dQw4w9WgXcQ', 'not your profile'],
            'a facebook share link' => ['facebook', 'https://www.facebook.com/sharer/sharer.php?u=x', 'not your profile'],
            'a facebook page number gone' => ['facebook', 'facebook.com/profile.php', 'missing the page number'],
        ];
    }

    #[DataProvider('asked')]
    public function test_what_cannot_be_read_with_confidence_is_asked_about_and_never_made_up(string $platform, string $typed, string $says): void
    {
        $result = SocialProfile::resolve($platform, $typed);

        $this->assertFalse($result->ok());
        $this->assertNull($result->value, 'no profile is invented');
        $this->assertSame($typed, $result->typed, 'what the person typed is kept');
        $this->assertStringContainsString($says, (string) $result->message);
    }

    public function test_nothing_typed_is_nothing_stored(): void
    {
        $result = SocialProfile::resolve('instagram', '   ');

        $this->assertTrue($result->ok());
        $this->assertTrue($result->isEmpty());
        $this->assertNull($result->value);
        $this->assertFalse($result->changed());
    }

    public function test_a_link_already_in_its_standard_form_is_not_a_change(): void
    {
        $this->assertFalse(SocialProfile::resolve('x', 'https://x.com/mybusiness')->changed());
        $this->assertTrue(SocialProfile::resolve('x', '@mybusiness')->changed());
    }

    public function test_every_link_slot_a_profile_offers_is_known_here(): void
    {
        $this->assertSame(['linkedin', 'facebook', 'instagram', 'x', 'youtube'], array_keys(SocialProfile::PLATFORMS));
        foreach (array_keys(SocialProfile::PLATFORMS) as $platform) {
            $this->assertNotSame('', SocialProfile::hint($platform));
        }
    }
}
