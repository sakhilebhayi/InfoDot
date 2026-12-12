<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Models\Team;
use App\Models\User;
use App\Support\PlatformSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Refactoring Phase 4f: pins PlatformSearch::search exactly (the list it returns, in order, and who is asked) so the
 * method can be split into its four steps without a result changing.
 */
class PlatformSearchPinTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $user = User::factory()->create(['email_verified_at' => Carbon::now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false, 'name' => 'Northwind']);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    private function pointer(Team $team, string $platform, string $type): Resource
    {
        return Resource::create(['team_id' => $team->id, 'type' => $type, 'platform' => $platform, 'platform_object_uuid' => (string) Str::uuid(), 'path' => '/o/x']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ecosystem.trusted_domains' => ['infodot.co.za'],
            'ecosystem.search_platforms' => ['files', 'docs'],
            'ecosystem.service_secrets' => ['files' => 'files-secret', 'docs' => 'docs-secret'],
            'ecosystem.platforms.files' => ['name' => 'Dot.Files', 'url' => 'https://files.infodot.co.za', 'icon' => 'folder', 'active' => true],
            'ecosystem.platforms.docs' => ['url' => 'https://doc.infodot.co.za', 'icon' => 'description', 'active' => true],
        ]);
        $this->swap(HttpFactory::class, new HttpFactory);
    }

    public function test_the_list_is_exact_in_order_cut_to_five_rows_a_platform_and_labels_cut_to_140(): void
    {
        $user = $this->owner();
        $team = $user->currentTeam;
        $files = [$this->pointer($team, 'files', 'file'), $this->pointer($team, 'files', 'sheet'), $this->pointer($team, 'files', 'file'), $this->pointer($team, 'files', 'file'), $this->pointer($team, 'files', 'file')];
        $doc = $this->pointer($team, 'docs', 'document');
        $long = str_repeat('é', 150);

        Http::fake([
            'files.infodot.co.za/*' => Http::response(['results' => [
                'not a row',
                ['resource' => $files[0]->uuid, 'title' => $long],
                ['resource' => $files[1]->uuid, 'title' => 'Sheet'],
                ['resource' => $files[2]->uuid, 'title' => ''],
                ['resource' => 42, 'title' => 'Number pointer'],
                ['resource' => $files[3]->uuid, 'title' => 'Sixth row, never read'],
                ['resource' => $files[4]->uuid, 'title' => 'Seventh row, never read'],
            ]]),
            'doc.infodot.co.za/*' => Http::response(['results' => [['resource' => $doc->uuid, 'title' => 'Policy']]]),
        ]);

        $this->assertSame([
            ['kind' => 'file', 'label' => str_repeat('é', 140), 'url' => route('resources.open', ['resource' => $files[0]->uuid]), 'platform' => 'Dot.Files', 'icon' => 'draft'],
            ['kind' => 'sheet', 'label' => 'Sheet', 'url' => route('resources.open', ['resource' => $files[1]->uuid]), 'platform' => 'Dot.Files', 'icon' => 'draft'],
            ['kind' => 'document', 'label' => 'Policy', 'url' => route('resources.open', ['resource' => $doc->uuid]), 'platform' => 'docs', 'icon' => 'description'],
        ], PlatformSearch::search($user, $team, '  policy  '));

        Http::assertSent(fn (Request $r) => json_decode($r->body(), true)['q'] === 'policy');
    }

    public function test_a_platform_without_a_secret_or_an_address_is_not_asked(): void
    {
        $user = $this->owner();
        config(['ecosystem.service_secrets.docs' => '']);
        Http::fake(['*' => Http::response(['results' => []])]);

        $this->assertSame([], PlatformSearch::search($user, $user->currentTeam, 'policy'));
        $this->assertSame(['https://files.infodot.co.za/api/ecosystem/search'], collect(Http::recorded())->map(fn ($p) => $p[0]->url())->all());
    }

    public function test_with_no_platform_left_to_ask_nothing_is_sent(): void
    {
        $user = $this->owner();
        config(['ecosystem.service_secrets' => ['files' => 'files-secret'], 'ecosystem.platforms.files.active' => false]);
        Http::fake();

        $this->assertSame([], PlatformSearch::search($user, $user->currentTeam, 'policy'));
        Http::assertNothingSent();
    }

    public function test_no_one_is_asked_without_a_company_for_a_company_without_an_id_or_for_two_letters_after_trimming(): void
    {
        $user = $this->owner();
        Http::fake();
        $noId = $user->currentTeam->replicate();
        $noId->uuid = '';

        $this->assertSame([], PlatformSearch::search($user, null, 'policy'));
        $this->assertSame([], PlatformSearch::search($user, $noId, 'policy'));
        $this->assertSame([], PlatformSearch::search($user, $user->currentTeam, '  ab  '));
        Http::assertNothingSent();
    }

    public function test_when_asking_fails_altogether_it_is_logged_and_nothing_is_found(): void
    {
        $user = $this->owner();
        Http::shouldReceive('pool')->once()->andThrow(new RuntimeException('down'));
        Log::spy();

        $this->assertSame([], PlatformSearch::search($user, $user->currentTeam, 'policy'));
        Log::shouldHaveReceived('warning')->once()->with('Cross-platform search failed.', ['error' => 'RuntimeException']);
    }
}
