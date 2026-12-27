<?php

namespace Tests\Feature\Growth;

use App\Mail\DigestMail;
use App\Models\DigestEdition;
use App\Models\Team;
use App\Models\User;
use App\Services\Digest\DigestConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Jetstream\Jetstream;
use Tests\TestCase;

/** Business Growth Digest D2 (owner decisions 2026-12-15): opt-in only, asked once, recorded, and one click to stop. */
class DigestConsentTest extends TestCase
{
    use RefreshDatabase;

    private function signUp(string $email, bool $digest): User
    {
        $this->post('/register', array_filter([
            'name' => 'Sign Up', 'email' => $email, 'password' => 'green-kettle-river-9', 'password_confirmation' => 'green-kettle-river-9',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(), 'digest' => $digest ? '1' : null,
        ], fn ($v) => $v !== null))->assertRedirect();
        $this->post('/logout');

        return User::where('email', $email)->sole();
    }

    private function log(User $user): array
    {
        return DB::table('digest_consents')->where('user_id', $user->id)->orderBy('id')->get(['action', 'source'])->map(fn ($r) => $r->action.':'.$r->source)->all();
    }

    public function test_the_sign_up_box_is_unticked_and_only_a_tick_subscribes(): void
    {
        $this->get('/register')->assertOk()->assertSee('Send me the InfoDot Business Growth Digest')
            ->assertDontSee('name="digest" id="digest" value="1" checked', false);

        $no = $this->signUp('no@example.com', false);
        $this->assertNull($no->digest_opted_in_at);
        $this->assertNotNull($no->digest_asked_at);
        $this->assertSame(['declined:signup'], $this->log($no));

        $yes = $this->signUp('yes@example.com', true);
        $this->assertNotNull($yes->digest_opted_in_at);
        $this->assertSame(['opt_in:signup'], $this->log($yes));
        $this->assertFalse(app(DigestConsent::class)->shouldInvite($yes));
    }

    public function test_nobody_already_on_infodot_is_a_reader_until_they_choose(): void
    {
        User::factory()->count(3)->create(['email_verified_at' => now()]);

        $this->assertSame(0, DigestConsent::emailReaders()->count());
    }

    public function test_the_settings_switch_turns_it_on_and_off_and_chooses_how_it_arrives(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user)->get(route('notices.preferences'))->assertOk()->assertSee('Send me the Business Growth Digest');

        $this->actingAs($user)->post(route('notices.preferences.update'), ['digest' => '1', 'digest_email' => '0', 'digest_in_app' => '1'])->assertRedirect();
        $user->refresh();
        $this->assertNotNull($user->digest_opted_in_at);
        $this->assertFalse($user->digest_email);
        $this->assertSame(0, DigestConsent::emailReaders()->count());

        $this->actingAs($user)->post(route('notices.preferences.update'), ['digest' => '1', 'digest_email' => '1', 'digest_in_app' => '1'])->assertRedirect();
        $this->assertSame(1, DigestConsent::emailReaders()->count());

        $this->actingAs($user)->post(route('notices.preferences.update'), ['digest' => '0'])->assertRedirect();
        $this->assertNull($user->fresh()->digest_opted_in_at);
        $this->assertSame(['opt_in:settings', 'opt_in:settings', 'opt_out:settings'], $this->log($user));

        // A form without the switch leaves the choice alone.
        $this->actingAs($user)->post(route('notices.preferences.update'), ['journey_emails' => '1'])->assertRedirect();
        $this->assertSame(3, count($this->log($user)));
    }

    public function test_the_business_home_asks_once_and_either_answer_hides_it(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('data-digest-invite', false);
        $this->actingAs($owner)->from(route('dashboard'))->post(route('digest.answer'), ['answer' => 'no'])->assertRedirect(route('dashboard'));
        $this->assertNull($owner->fresh()->digest_opted_in_at);
        $this->actingAs($owner->fresh())->get(route('dashboard'))->assertOk()->assertDontSee('data-digest-invite', false);

        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)->post(route('digest.answer'), ['answer' => 'yes'])->assertRedirect();
        $this->assertNotNull($other->fresh()->digest_opted_in_at);
        $this->assertSame(['opt_in:invite'], $this->log($other));
    }

    public function test_the_email_link_stops_the_digest_with_a_valid_signature_only(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        app(DigestConsent::class)->optIn($user, 'settings');
        $url = URL::signedRoute('digest.unsubscribe', ['user' => $user->id]);

        $this->followingRedirects()->get($url)->assertOk()->assertSee('Stop the Business Growth Digest?');
        $this->assertNotNull($user->fresh()->digest_opted_in_at);
        $this->post('/digest/unsubscribe/'.$user->id)->assertForbidden();
        $this->post($url)->assertOk()->assertSee('You will not get the digest');
        $this->assertNull($user->fresh()->digest_opted_in_at);
        $this->assertSame(['opt_in:settings', 'opt_out:unsubscribe'], $this->log($user));
        $this->assertNull($user->fresh()->journey_emails_off_at);
    }

    public function test_every_digest_email_carries_the_unsubscribe_link_and_header(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $edition = DigestEdition::create(['slug' => 'e', 'theme' => 'knowledge', 'title' => 'T', 'opening' => 'O', 'send_at' => now(), 'status' => DigestEdition::DRAFT]);
        $mail = new DigestMail($edition->load('sections'), $user);

        $this->assertStringContainsString('/digest/unsubscribe/'.$user->id, $mail->unsubscribeUrl());
        $this->assertSame('List-Unsubscribe=One-Click', $mail->headers()->text['List-Unsubscribe-Post']);
        $html = $mail->render();
        $this->assertStringContainsString('Stop the digest', $html);
        $this->assertStringContainsString('Account and security emails are not affected', $html);
    }

    public function test_the_privacy_policy_explains_the_digest(): void
    {
        foreach (['/policy', '/privacy-policy'] as $url) {
            $text = html_entity_decode(strip_tags((string) $this->followingRedirects()->get($url)->assertOk()->getContent()), ENT_QUOTES | ENT_HTML5);

            $this->assertStringContainsString('send you the InfoDot Business Growth Digest', $text);
            $this->assertStringContainsString('4. The Business Growth Digest', $text);
            $this->assertStringContainsString('The box is never ticked for you, and we ask only once.', $text);
            $this->assertStringContainsString('for one year after you stop the digest or close your account', $text);
            // The digest does not read a business's stage or industry, so the policy does not say it does.
            $this->assertStringNotContainsString('stage and industry', $text);
        }
    }
}
