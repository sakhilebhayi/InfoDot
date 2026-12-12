<?php

namespace Tests\Feature\Onboarding;

use App\Models\CompanyProfileImport;
use App\Models\Team;
use App\Models\User;
use App\Services\Onboarding\DocumentExtractor;
use App\Services\Onboarding\WebsiteExtractor;
use App\Services\Sso\PlatformContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Characterisation of Onboarding\BusinessController paths the other onboarding suites leave open: a person who already has a business (with and
 * without "another", with the create gate allowed or denied, with or without a pending platform sign-in), extractors that fail unexpectedly, and
 * the exact redirects and messages of store().
 */
class BusinessOnboardingGapsTest extends TestCase
{
    use RefreshDatabase;

    private const PENDING = 'http://localhost/oauth/authorize?client_id=gaps-test&response_type=code';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        RateLimiter::clear('company-import:1');
        RateLimiter::clear('company-import:2');
    }

    /** A person with only the personal workspace. */
    private function newPerson(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => true, 'name' => 'Personal']);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    /** A person who already owns a business. */
    private function personWithBusiness(): User
    {
        $user = $this->newPerson();
        Team::factory()->create(['user_id' => $user->id, 'personal_team' => false, 'name' => 'First Venture Ltd']);

        return $user->fresh();
    }

    private function companyForm(array $over = []): array
    {
        return $over + ['name' => 'Dlamini Freight', 'industry' => 'logistics', 'description' => 'We move freight.', 'visibility' => 'private'];
    }

    /** The pending platform sign-in, as PlatformContext would answer it; everything else about the context stays real. */
    private function withPendingSignIn(): void
    {
        $this->partialMock(PlatformContext::class, fn ($mock) => $mock->shouldReceive('pendingUrl')->andReturn(self::PENDING));
    }

    /** The team policy allows creating today; this denies only "create a team" (the controller passes a new Team instance) so the 403 branch can be reached. */
    private function denyCreatingTeams(): void
    {
        Gate::before(fn ($user, string $ability, array $arguments) => $ability === 'create' && ($arguments[0] ?? null) instanceof Team ? false : null);
    }

    private function textFile(string $body = 'Some text.', string $name = 'profile.txt'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $body);
    }

    private function failingWebsiteExtractor(): void
    {
        $this->mock(WebsiteExtractor::class, fn ($mock) => $mock->shouldReceive('extract')->once()->andThrow(new \RuntimeException('parser exploded')));
    }

    private function failingDocumentExtractor(): void
    {
        $this->mock(DocumentExtractor::class, fn ($mock) => $mock->shouldReceive('extract')->once()->andThrow(new \RuntimeException('parser exploded')));
    }

    // ------------------------------------------------------------------------------------------------ already has a business, no "another"

    public function test_without_another_a_person_with_a_business_goes_to_the_dashboard_from_every_action(): void
    {
        $user = $this->personWithBusiness();
        $this->mock(WebsiteExtractor::class, fn ($mock) => $mock->shouldNotReceive('extract'));
        $this->mock(DocumentExtractor::class, fn ($mock) => $mock->shouldNotReceive('extract'));

        $this->actingAs($user)->get(route('onboarding.business'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->post(route('onboarding.business.website'), ['website' => 'example.co.za'])->assertRedirect(route('dashboard'));
        $this->actingAs($user)->post(route('onboarding.business.document'), ['document' => $this->textFile()])->assertRedirect(route('dashboard'));
        $this->actingAs($user)->post(route('onboarding.business.store'), $this->companyForm())->assertRedirect(route('dashboard'));

        $this->assertSame(0, CompanyProfileImport::count(), 'nothing is started');
        $this->assertSame(1, $user->ownedTeams()->where('personal_team', false)->count());
    }

    public function test_without_another_a_person_with_a_business_goes_to_the_pending_sign_in_from_every_action(): void
    {
        $user = $this->personWithBusiness();
        $this->withPendingSignIn();

        $this->actingAs($user)->get(route('onboarding.business'))->assertRedirect(self::PENDING);
        $this->actingAs($user)->post(route('onboarding.business.website'), ['website' => 'example.co.za'])->assertRedirect(self::PENDING);
        $this->actingAs($user)->post(route('onboarding.business.document'), ['document' => $this->textFile()])->assertRedirect(self::PENDING);
        $this->actingAs($user)->post(route('onboarding.business.store'), $this->companyForm())->assertRedirect(self::PENDING);

        $this->assertSame(0, CompanyProfileImport::count());
    }

    public function test_the_already_has_a_business_redirect_comes_before_validation(): void
    {
        $user = $this->personWithBusiness();

        $this->actingAs($user)->post(route('onboarding.business.website'), [])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('onboarding.business.document'), [])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('onboarding.business.store'), [])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
    }

    // ------------------------------------------------------------------------------------------------ another=1, create gate denied

    public function test_with_another_and_the_create_gate_denied_every_action_is_forbidden_before_validation(): void
    {
        $user = $this->personWithBusiness();
        $this->denyCreatingTeams();

        $this->actingAs($user)->get(route('onboarding.business', ['another' => 1]))->assertForbidden();
        $this->actingAs($user)->post(route('onboarding.business.website'), ['another' => 1])->assertForbidden();
        $this->actingAs($user)->post(route('onboarding.business.document'), ['another' => 1])->assertForbidden();
        $this->actingAs($user)->post(route('onboarding.business.store'), ['another' => 1])->assertForbidden();

        $this->assertSame(0, CompanyProfileImport::count());
    }

    public function test_with_another_the_gate_is_asked_even_for_a_person_with_no_business_yet(): void
    {
        $this->denyCreatingTeams();

        $this->actingAs($this->newPerson())->get(route('onboarding.business', ['another' => 1]))->assertForbidden();
    }

    // ------------------------------------------------------------------------------------------------ another=1, allowed

    public function test_with_another_and_allowed_the_form_shows(): void
    {
        $this->actingAs($this->personWithBusiness())->get(route('onboarding.business', ['another' => 1]))->assertOk()
            ->assertViewIs('onboarding.business')->assertViewHas('another', true);
    }

    public function test_with_another_a_website_read_returns_to_the_form_with_the_import_and_another_kept(): void
    {
        $user = $this->personWithBusiness();
        $this->mock(WebsiteExtractor::class, fn ($mock) => $mock->shouldReceive('extract')->once()->with('example.co.za')->andReturn([
            'host' => 'example.co.za',
            'pages' => ['https://example.co.za'],
            'fields' => ['name' => ['value' => 'Example Traders', 'confidence' => 0.9], 'website' => ['value' => 'https://example.co.za', 'confidence' => 1.0]],
        ]));

        $response = $this->actingAs($user)->post(route('onboarding.business.website'), ['website' => 'example.co.za', 'another' => 1]);

        $import = CompanyProfileImport::sole();
        $response->assertRedirect(route('onboarding.business', ['import' => $import->id, 'another' => 1]));
        $this->assertSame('http://localhost/onboarding/business?import='.$import->id.'&another=1', $response->headers->get('Location'));
        $this->assertSame(['website', 'draft', 'example.co.za'], [$import->source, $import->status, $import->source_ref]);
    }

    public function test_with_another_a_document_read_returns_to_the_form_with_the_import_and_another_kept(): void
    {
        $user = $this->personWithBusiness();
        $this->mock(DocumentExtractor::class, fn ($mock) => $mock->shouldReceive('extract')->once()->andReturn([
            'name' => 'profile.txt',
            'kind' => 'text',
            'fields' => ['name' => ['value' => 'Example Traders', 'confidence' => 0.8]],
        ]));

        $response = $this->actingAs($user)->post(route('onboarding.business.document'), ['document' => $this->textFile(), 'another' => 1]);

        $import = CompanyProfileImport::sole();
        $this->assertSame('http://localhost/onboarding/business?import='.$import->id.'&another=1', $response->headers->get('Location'));
        $this->assertSame(['document', 'draft', 'profile.txt'], [$import->source, $import->status, $import->source_ref]);
    }

    public function test_with_another_a_failed_read_goes_back_to_the_form_with_only_another_kept(): void
    {
        $user = $this->personWithBusiness();
        Exceptions::fake();
        $this->failingWebsiteExtractor();
        $this->failingDocumentExtractor();

        $this->actingAs($user)->post(route('onboarding.business.website'), ['website' => 'example.co.za', 'another' => 1])
            ->assertRedirect('http://localhost/onboarding/business?another=1');
        $this->actingAs($user)->post(route('onboarding.business.document'), ['document' => $this->textFile(), 'another' => 1])
            ->assertRedirect('http://localhost/onboarding/business?another=1');
    }

    // ------------------------------------------------------------------------------------------------ extractors that fail unexpectedly

    public function test_a_website_reader_that_throws_gives_a_plain_message_keeps_input_and_abandons_the_import(): void
    {
        $user = $this->newPerson();
        Exceptions::fake();
        $this->failingWebsiteExtractor();

        $this->actingAs($user)->post(route('onboarding.business.website'), ['website' => 'example.co.za'])
            ->assertRedirect(route('onboarding.business'))
            ->assertSessionHasErrors(['website' => 'We could not read that website. You can type the details in instead.'])
            ->assertSessionHasInput('website', 'example.co.za');

        $import = CompanyProfileImport::sole();
        $this->assertSame([CompanyProfileImport::WEBSITE, CompanyProfileImport::ABANDONED], [$import->source, $import->status]);
        $this->assertSame('We could not read that website. You can type the details in instead.', session('errors')->first('website'));
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'parser exploded');
    }

    public function test_a_document_reader_that_throws_gives_a_plain_message_without_input_and_abandons_the_import(): void
    {
        $user = $this->newPerson();
        Exceptions::fake();
        $this->failingDocumentExtractor();

        $this->actingAs($user)->post(route('onboarding.business.document'), ['document' => $this->textFile()])
            ->assertRedirect(route('onboarding.business'))
            ->assertSessionHasErrors(['document' => 'We could not read that file. You can type the details in instead.']);

        $this->assertNull(session('_old_input'), 'the document path does not flash input back');
        $import = CompanyProfileImport::sole();
        $this->assertSame([CompanyProfileImport::DOCUMENT, CompanyProfileImport::ABANDONED], [$import->source, $import->status]);
        $this->assertSame('We could not read that file. You can type the details in instead.', session('errors')->first('document'));
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'parser exploded');
    }

    public function test_a_document_with_no_company_details_says_so_exactly_and_abandons_the_import(): void
    {
        $user = $this->newPerson();

        $this->actingAs($user)->post(route('onboarding.business.document'), ['document' => $this->textFile('Just some notes about lunch.')])
            ->assertRedirect(route('onboarding.business'))->assertSessionHasErrors('document');

        $this->assertSame('We could not find company details in that file. You can type them in instead.', session('errors')->first('document'));
        $import = CompanyProfileImport::sole();
        $this->assertSame([CompanyProfileImport::DOCUMENT, CompanyProfileImport::ABANDONED, 'profile.txt'], [$import->source, $import->status, $import->source_ref]);
        $this->assertNull($import->extracted);
    }

    // ------------------------------------------------------------------------------------------------ store

    public function test_store_with_another_goes_to_the_dashboard_naming_the_new_active_company(): void
    {
        $user = $this->personWithBusiness();

        $this->actingAs($user)->post(route('onboarding.business.store'), $this->companyForm(['name' => 'Second Venture Ltd', 'another' => 1]))
            ->assertRedirect(route('dashboard'))->assertSessionHas('status', 'Second Venture Ltd is created and is now your active company.');

        $this->assertSame('Second Venture Ltd', $user->fresh()->currentTeam->name);
    }

    public function test_store_with_another_ignores_a_pending_sign_in(): void
    {
        $user = $this->personWithBusiness();
        $this->withPendingSignIn();

        $this->actingAs($user)->post(route('onboarding.business.store'), $this->companyForm(['name' => 'Second Venture Ltd', 'another' => 1]))
            ->assertRedirect(route('dashboard'))->assertSessionHas('status', 'Second Venture Ltd is created and is now your active company.');
    }

    public function test_store_for_a_first_business_goes_to_recommendations_with_a_status(): void
    {
        $this->actingAs($this->newPerson())->post(route('onboarding.business.store'), $this->companyForm())
            ->assertRedirect(route('onboarding.recommendations'))->assertSessionHas('status', 'Your business is set up.');

        $this->assertSame(CompanyProfileImport::CONFIRMED, CompanyProfileImport::sole()->status);
    }

    public function test_store_for_a_first_business_with_a_pending_sign_in_continues_it_without_a_status(): void
    {
        $this->withPendingSignIn();

        $this->actingAs($this->newPerson())->post(route('onboarding.business.store'), $this->companyForm())
            ->assertRedirect(self::PENDING)->assertSessionMissing('status');

        $this->assertSame(1, Team::where('name', 'Dlamini Freight')->count());
    }

    public function test_store_when_the_team_action_refuses_goes_back_with_input_and_errors_and_leaves_a_draft(): void
    {
        $user = $this->newPerson();

        // A description passes the controller's own checks; the missing visibility is refused inside confirm() by the team action.
        $this->actingAs($user)->from(route('onboarding.business'))->post(route('onboarding.business.store'), ['name' => 'No Choice Ltd', 'description' => 'We move freight.'])
            ->assertRedirect(route('onboarding.business'))
            ->assertSessionHasErrors('visibility')
            ->assertSessionHasInput('name', 'No Choice Ltd')
            ->assertSessionHasInput('description', 'We move freight.');

        $this->assertSame(0, Team::where('name', 'No Choice Ltd')->count());
        $import = CompanyProfileImport::sole();
        $this->assertSame([CompanyProfileImport::MANUAL, CompanyProfileImport::DRAFT], [$import->source, $import->status], 'the manual import is left open');
    }
}
