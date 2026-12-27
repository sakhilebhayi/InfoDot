<?php

namespace Tests\Feature\Knowledge;

use App\Models\BusinessProcess;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Services\Knowledge\LinkRecord;
use App\Services\Processes\ProcessService;
use App\Support\Knowledge\LinkedContent;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Knowledge\Concerns\MakesCommunity;
use Tests\TestCase;

/** Business navigation N1: the links the library holds are shown to a signed-in person, both ways, and never lead to unpublished work. */
class LinkedContentTest extends TestCase
{
    use MakesCommunity;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.dopemine.secret' => null]);
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->where('slug', 'invoicing-and-following-up')->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function owner(): User
    {
        $owner = $this->person();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Mokoena Builders']);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return $owner->fresh();
    }

    private function main(string $html): string
    {
        return (string) strstr($html, '<main');
    }

    private function guide(string $visibility = 'public'): Solutions
    {
        $guide = $this->solution($this->person(), $visibility, 'Get paid on time');
        $guide->forceFill(['seed_key' => 'getting-paid-on-time'])->save();

        app(LinkRecord::class)->rebuild();

        return $guide;
    }

    /** @param array<string, mixed> $library */
    private function asked(string $title, array $library, string $key, string $visibility = 'public'): Questions
    {
        $question = $this->question($this->person(), $visibility, $title);
        $question->forceFill(['seed_key' => $key, 'library' => $library])->save();

        app(LinkRecord::class)->rebuild();

        return $question;
    }

    public function test_a_signed_in_answer_shows_its_guide_process_tool_and_the_questions_the_library_names(): void
    {
        $owner = $this->owner();
        $guide = $this->guide();
        $inReview = ProcessTemplate::query()->where('status', '!=', ProcessTemplate::PUBLISHED)->firstOrFail();
        $next = $this->asked('What goes on a tax invoice?', [], 'tax-invoice');
        $private = $this->asked('What do we charge Acme?', [], 'acme', 'company');
        $this->question($this->person(), 'public', 'How long do late customers usually wait?');
        $question = $this->asked('How do I get late customers to pay?', [
            'processes' => ['invoicing-and-following-up', $inReview->slug], 'solutions' => ['getting-paid-on-time'],
            'platforms' => ['Dot.Finance'], 'related' => ['tax-invoice', 'acme'],
        ], 'late-customers');

        $html = $this->main($this->actingAs($owner)->get('/question/view/'.$question->id)->assertOk()->getContent());

        $this->assertStringContainsString('Put it to work', $html);
        $this->assertStringContainsString(route('solutions.view', ['id' => $guide->id]), $html);
        $this->assertStringContainsString(route('business.processes.template', [$owner->currentTeam, 'invoicing-and-following-up']), $html);
        $this->assertStringContainsString('Dot.Finance', $html);
        $this->assertStringContainsString('Related questions', $html);
        $this->assertStringContainsString($next->question, $html);
        $this->assertStringNotContainsString($inReview->title, $html, 'a process in review is not linked');
        $this->assertStringNotContainsString($private->question, $html, 'a company question is not linked');
        $this->assertStringNotContainsString('How long do late customers usually wait?', $html, 'word matching gives way to what the library names');
    }

    public function test_someone_without_a_business_is_sent_to_the_public_process_and_the_platform_page(): void
    {
        $question = $this->asked('How do I get late customers to pay?', ['processes' => ['invoicing-and-following-up'], 'platforms' => ['Dot.Finance']], 'late-customers');

        $html = $this->main($this->actingAs($this->person())->get('/question/view/'.$question->id)->assertOk()->getContent());

        $this->assertStringContainsString(route('process-library.show', 'invoicing-and-following-up'), $html);
        $this->assertStringContainsString(route('platforms.show', 'finance'), $html);
        $this->assertStringNotContainsString('/platforms/finance/launch', $html);
    }

    public function test_a_question_the_library_does_not_know_keeps_word_matching_and_has_no_empty_box(): void
    {
        $question = $this->question($this->person(), 'public', 'How do we count the till float?');
        $this->question($this->person(), 'public', 'Who recounts the till float at night?');

        $this->actingAs($this->person())->get('/question/view/'.$question->id)->assertOk()
            ->assertDontSee('Put it to work')->assertSee('More like this')->assertSee('Who recounts the till float at night?');
    }

    public function test_a_guide_shows_its_process_and_the_questions_that_name_it_main_subject_first(): void
    {
        $guide = $this->guide();
        $this->asked('How do I check a new customer?', ['solutions' => ['something-else', 'getting-paid-on-time']], 'check-customer');
        $main = $this->asked('How do I get late customers to pay?', ['solutions' => ['getting-paid-on-time']], 'late-customers');
        $this->asked('What do we charge Acme?', ['solutions' => ['getting-paid-on-time']], 'acme', 'company');
        $this->asked('A question about another guide', ['solutions' => ['getting-paid-on-time-abroad']], 'other');

        $linked = app(LinkedContent::class)->solution($guide);
        $this->assertSame([$main->question, 'How do I check a new customer?'], $linked['questions']->pluck('question')->all());

        $this->actingAs($this->person())->get('/solution/view/'.$guide->id)->assertOk()
            ->assertSee('Put it to work')->assertSee(route('process-library.show', 'invoicing-and-following-up'))
            ->assertSee('Questions about this')->assertSee($main->question);
    }

    public function test_a_process_shows_its_guide_and_answers_to_a_visitor_and_inside_a_business(): void
    {
        $guide = $this->guide();
        $question = $this->asked('How do I get late customers to pay?', ['processes' => ['invoicing-and-following-up']], 'late-customers');
        $template = ProcessTemplate::where('slug', 'invoicing-and-following-up')->firstOrFail();
        $owner = $this->owner();
        $process = app(ProcessService::class)->createFromTemplate($owner->currentTeam, $owner, $template, null);
        app(ProcessService::class)->submit($process->draft, $owner);
        app(ProcessService::class)->approve($process->fresh()->draft, $owner);

        $this->get(route('process-library.show', $template))->assertOk()->assertSee('Guides and answers about this')->assertSee($guide->solution_title)->assertSee($question->question);

        foreach ([route('business.processes.template', [$owner->currentTeam, $template]), route('business.processes.show', [$owner->currentTeam, BusinessProcess::firstOrFail()])] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertSee($guide->solution_title)->assertSee($question->question);
        }
    }

    public function test_a_guide_or_question_no_longer_public_is_not_linked_from_its_process(): void
    {
        $guide = $this->guide('company');
        $question = $this->asked('How do I get late customers to pay?', ['processes' => ['invoicing-and-following-up']], 'late-customers');
        $question->forceFill(['hidden_at' => now()])->save();

        $this->get(route('process-library.show', 'invoicing-and-following-up'))->assertOk()
            ->assertDontSee('Guides and answers about this')->assertDontSee($guide->solution_title)->assertDontSee($question->question);
    }

    public function test_every_guide_a_process_names_is_read_from_its_list(): void
    {
        $template = new ProcessTemplate(['based_on' => 'stage-1/one-page-business-plan, stage-1/finding-your-first-customers']);
        $this->assertSame(['one-page-business-plan', 'finding-your-first-customers'], LinkedContent::guideKeys($template));
        $this->assertSame([], LinkedContent::guideKeys(new ProcessTemplate));
    }
}
