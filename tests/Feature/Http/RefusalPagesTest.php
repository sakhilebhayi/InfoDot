<?php

namespace Tests\Feature\Http;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A refusal the app writes in its own words (a 409 for a company switched since the page opened, a 422 for a collection
 * limit) reaches the person on a page that says it and offers a way back. Laravel has no page for 409 or 422, so before
 * these pages the person saw a bare "Conflict" and the message was lost. Anything else keeps the page's own general wording.
 */
class RefusalPagesTest extends TestCase
{
    use RefreshDatabase;

    /** The app's own words, as the controllers write them. */
    private const OWN = [
        409 => 'You have switched company since this page was opened. Go back and try again.',
        422 => 'You can keep up to 20 collections.',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->post('/_refusal/{code}/{own?}', fn (int $code, ?string $own = null) => abort($code, $own === null ? '' : self::OWN[$code]));
    }

    public function test_a_409_shows_the_app_s_own_message_and_a_way_back(): void
    {
        $this->actingAs(User::factory()->create())->post('/_refusal/409/own')
            ->assertStatus(409)
            ->assertSee('You have switched company since this page was opened. Go back and try again.')
            ->assertSee('Go back');
    }

    public function test_a_422_shows_the_app_s_own_message(): void
    {
        $this->actingAs(User::factory()->create())->post('/_refusal/422/own')
            ->assertStatus(422)
            ->assertSee('You can keep up to 20 collections.')
            ->assertSee('Go back');
    }

    public function test_without_a_message_the_page_keeps_general_words(): void
    {
        $this->post('/_refusal/409')->assertStatus(409)->assertSee('This could not be done as things stand');
        $this->post('/_refusal/422')->assertStatus(422)->assertSee('That could not be accepted');
    }
}
