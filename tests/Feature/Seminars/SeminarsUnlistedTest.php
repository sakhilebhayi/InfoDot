<?php

namespace Tests\Feature\Seminars;

use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\BusinessTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-11: seminars keep working, but no menu, page or text points to them while SEMINARS_LISTED is off (the default).
 */
class SeminarsUnlistedTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
    }

    public function test_nothing_links_to_seminars_while_they_are_unlisted_but_the_page_still_works(): void
    {
        $this->assertFalse((bool) config('seminars.listed'));
        $member = $this->member();

        foreach (['/home', '/notifications', '/notifications/settings', '/business-tools', '/earn'] as $url) {
            $html = (string) $this->actingAs($member)->get($url)->getContent();
            $this->assertStringNotContainsString('href="'.route('seminars').'"', $html, $url);
            $text = strip_tags($html);
            $at = stripos($text, 'seminar');
            $this->assertFalse($at, $url.': '.($at === false ? '' : substr($text, max(0, $at - 120), 240)));
        }
        foreach (BusinessTools::journey() as $stage) {
            foreach ($stage['infodot'] ?? [] as $item) {
                $this->assertStringNotContainsStringIgnoringCase('seminar', $item['title'].' '.$item['body']);
            }
        }

        // The seminars themselves are untouched: the page opens for anyone who has the address.
        $this->actingAs($member)->get(route('seminars'))->assertOk();
    }

    public function test_saving_notification_settings_leaves_the_hidden_seminar_choice_as_it_was(): void
    {
        $member = $this->member();
        NotificationPreference::create(['user_id' => $member->id, 'category' => 'seminars', 'popup' => true, 'email' => 'off']);

        $this->actingAs($member)->post(route('notices.preferences.update'), ['knowledge_in_app' => '1'])->assertRedirect(route('notices.preferences'));

        $row = NotificationPreference::where('user_id', $member->id)->where('category', 'seminars')->firstOrFail();
        $this->assertTrue((bool) $row->popup);
        $this->assertSame('off', $row->email);
    }

    public function test_switching_seminars_on_brings_the_link_back(): void
    {
        config(['seminars.listed' => true]);

        $this->actingAs($this->member())->get('/home')->assertOk()->assertSee('href="'.route('seminars').'"', false);
    }
}
