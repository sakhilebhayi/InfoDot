<?php

namespace Tests\Unit;

use App\Models\BusinessPack;
use App\Support\Earn\PackView;
use PHPUnit\Framework\TestCase;

class PackViewTest extends TestCase
{
    private function pack(array $attrs): BusinessPack
    {
        return (new BusinessPack)->forceFill($attrs);
    }

    public function test_steps_are_split_into_title_sentences_and_a_done_check(): void
    {
        $view = new PackView($this->pack(['steps' => "Step 1: Pick a subject: Pick one. Do a past paper. You are done when you can explain every answer.\nStep 2: Ask SACE: Email them. You are done when you hold the reply."]));
        $steps = $view->steps();

        $this->assertCount(2, $steps);
        $this->assertSame(1, $steps[0]['n']);
        $this->assertSame('Pick a subject', $steps[0]['title']);
        $this->assertSame(['Pick one.', 'Do a past paper.'], $steps[0]['sentences']);
        $this->assertSame('you can explain every answer.', $steps[0]['done']);
        $this->assertSame('you hold the reply.', $steps[1]['done']);
    }

    public function test_the_quoted_message_is_lifted_out_of_the_first_customer_section(): void
    {
        $view = new PackView($this->pack(['first_customer' => "Send to a parent: 'Hello, I tutor Grade 9 maths online. The first lesson is R___.'\nWhat to offer: a first lesson."]));

        $this->assertSame('Hello, I tutor Grade 9 maths online. The first lesson is R___.', $view->script());
        $this->assertCount(1, $view->firstCustomerRest());
        $this->assertSame('What to offer', $view->firstCustomerRest()[0]['label']);
    }

    public function test_price_notes_keep_the_worked_example_apart_and_plan_lines_become_weeks(): void
    {
        $view = new PackView($this->pack([
            'price_note' => 'Price in three parts. Example only, use your own costs: R120 plus R80.',
            'first_1000' => "Example only: 10 hours at R100.\nWeek 1: paperwork.\nWeeks 2 to 4: lessons.\nThis is a plan, not a prediction.",
        ]));

        $this->assertSame(['Price in three parts.'], $view->price()['rest']);
        $this->assertStringStartsWith('Example only', $view->price()['example'][0]);
        $plan = $view->plan();
        $this->assertSame(['Example only: 10 hours at R100.'], $plan['headline']);
        $this->assertSame('Weeks 2 to 4', $plan['weeks'][1]['label']);
        $this->assertSame(['This is a plan, not a prediction.'], $plan['notes']);
    }

    public function test_sources_become_links(): void
    {
        $view = new PackView($this->pack(['sources' => "Who must register: SACE: https://www.sace.org.za/page: undated\nLast reviewed: 2026-12-02."]));
        $s = $view->sources();

        $this->assertCount(1, $s);
        $this->assertSame('https://www.sace.org.za/page', $s[0]['url']);
        $this->assertSame('SACE', $s[0]['publisher']);
    }
}
