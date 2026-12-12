<?php

namespace Tests\Feature\CommandsActions;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 5d: pins roles:list as it is today: the empty message, the four columns, the "needs two-factor" wording for a role
 * held without secured sign-in, the suspended state, who is left out, the id order, and that it changes nothing.
 */
class ModeratorListPinTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['Email', 'Platform administrator', 'Moderator', 'State'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function account(string $email, array $flags = [], bool $twoFactor = false): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->forceFill($flags + ($twoFactor ? ['two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now()] : []))->save();

        return $user;
    }

    public function test_with_nobody_in_either_role_it_says_so_and_succeeds(): void
    {
        $this->account('plain@infodot.co.za');

        $this->artisan('roles:list')
            ->expectsOutput('Nobody holds either role.')
            ->doesntExpectOutputToContain('plain@infodot.co.za')
            ->assertExitCode(0);
    }

    public function test_every_combination_of_role_two_factor_and_state_is_shown_in_id_order(): void
    {
        $this->account('mod-secured@infodot.co.za', ['is_moderator' => true], true);
        $this->account('nobody@infodot.co.za');
        $this->account('admin-open@infodot.co.za', ['is_platform_admin' => true]);
        $this->account('both-secured@infodot.co.za', ['is_moderator' => true, 'is_platform_admin' => true], true);
        $this->account('both-open-suspended@infodot.co.za', ['is_moderator' => true, 'is_platform_admin' => true, 'suspended_at' => now()]);
        $this->account('mod-open@infodot.co.za', ['is_moderator' => true]);

        $this->artisan('roles:list')
            ->expectsTable(self::HEADERS, [
                ['mod-secured@infodot.co.za', 'no', 'yes', 'active'],
                ['admin-open@infodot.co.za', 'yes (needs two-factor)', 'no', 'active'],
                ['both-secured@infodot.co.za', 'yes', 'yes', 'active'],
                ['both-open-suspended@infodot.co.za', 'yes (needs two-factor)', 'yes (needs two-factor)', 'suspended'],
                ['mod-open@infodot.co.za', 'no', 'yes (needs two-factor)', 'active'],
            ])
            ->doesntExpectOutputToContain('nobody@infodot.co.za')
            ->doesntExpectOutputToContain('Nobody holds either role.')
            ->assertExitCode(0);
    }

    public function test_a_half_set_up_two_factor_counts_as_not_secured(): void
    {
        $this->account('pending@infodot.co.za', ['is_moderator' => true, 'two_factor_secret' => encrypt('test-secret')]);

        $this->artisan('roles:list')
            ->expectsTable(self::HEADERS, [['pending@infodot.co.za', 'no', 'yes (needs two-factor)', 'active']])
            ->assertExitCode(0);
    }

    public function test_listing_changes_nothing(): void
    {
        $user = $this->account('mod@infodot.co.za', ['is_moderator' => true]);
        $before = $user->fresh()->getAttributes();

        $this->artisan('roles:list')->assertExitCode(0);

        $this->assertSame($before, $user->fresh()->getAttributes());
    }
}
