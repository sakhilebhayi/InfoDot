<?php

namespace Tests\Feature\Knowledge;

use App\Actions\Fortify\CreateNewUser;
use App\Models\Questions;
use App\Models\User;
use App\Services\Growth\OnboardingFunnel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** Growth phase, 2027-01-01: the way in sits before the long read, for visitors only, and the page it was on is counted with the account. */
class JoinHereTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_meets_it_before_the_answer(): void
    {
        $official = User::factory()->withPersonalTeam()->create(['email' => (string) config('knowledge.official.email')]);
        $question = new Questions;
        $question->forceFill(['user_id' => $official->id, 'question' => 'How do I price a call-out fee?', 'description' => 'About it.', 'visibility' => Questions::VISIBILITY_PUBLIC])->save();

        $html = (string) $this->get(route('questions.view', ['qid' => $question->id]))->assertOk()->getContent();

        $this->assertStringContainsString('ix-joinhere', $html);
        $this->assertLessThan(strpos($html, 'id="readanswers-h"'), strpos($html, 'ix-joinhere'));
        $this->assertStringContainsString(route('register', ['from' => 'answers']), $html);
    }

    public function test_a_signed_in_person_never_sees_it(): void
    {
        $this->actingAs(User::factory()->withPersonalTeam()->create());

        $this->assertSame('', trim(Blade::render("@include('partials.join-here', ['from' => 'skills', 'say' => 'Words'])")));
    }

    public function test_every_source_has_a_name_in_the_growth_centre(): void
    {
        foreach (CreateNewUser::SIGNUP_SOURCES as $source) {
            $this->assertArrayHasKey($source, OnboardingFunnel::SOURCE_LABELS);
        }
    }
}
