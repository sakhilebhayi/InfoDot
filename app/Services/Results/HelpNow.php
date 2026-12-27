<?php

namespace App\Services\Results;

use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\User;
use App\Services\Journey\StuckQuestions;
use App\Services\Knowledge\SimilarContent;
use App\Support\Knowledge\LinkedContent;

/**
 * Guided onboarding G5: what to offer at once when something did not work, in one order: answers already written, another guide, the process
 * that fits, then asking other businesses. The Business Guide offers the same for the step a person is on, so both say the same thing. Only
 * public knowledge the library links to it; nothing is made up to fill the list.
 *
 * @phpstan-type Offer array{kind: string, title: string, url: string}
 */
class HelpNow
{
    public const ANSWER = 'answer';

    public const GUIDE = 'guide';

    public const PROCESS = 'process';

    public const ASK = 'ask';

    public const KINDS = [self::ANSWER => 'Answer', self::GUIDE => 'Guide', self::PROCESS => 'Process', self::ASK => 'Ask'];

    /** The most of each kind. */
    private const EACH = 2;

    public function __construct(private StuckQuestions $stuck, private LinkedContent $linked, private SimilarContent $similar) {}

    /** @return list<Offer> */
    public function forStep(ProcessRunStep $step): array
    {
        return $this->forRun($step->run, $step);
    }

    /** @return list<Offer> */
    public function forRun(ProcessRun $run, ?ProcessRunStep $step): array
    {
        $template = $run->process->sourceTemplate;
        $published = $template !== null && $template->isPublished();
        $about = $published ? $this->linked->process($template) : ['questions' => collect(), 'solutions' => collect()];
        $answers = $step === null ? $about['questions'] : $this->stuck->written($step->setRelation('run', $run), self::EACH);

        return [
            ...$answers->take(self::EACH)->map(fn (Questions $q): array => self::answer($q))->values()->all(),
            ...$about['solutions']->take(self::EACH)->map(fn (Solutions $s): array => ['kind' => self::GUIDE, 'title' => $s->solution_title, 'url' => route('solutions.view', ['id' => $s->id])])->values()->all(),
            ['kind' => self::ASK, 'title' => 'Ask other businesses', 'url' => route('seek', $step === null ? [] : ['step' => $step->id])],
        ];
    }

    /** @return list<Offer> */
    public function forSolution(Solutions $solution, User $user): array
    {
        $about = $this->linked->solution($solution);
        $guides = collect($this->similar->find($user, 'solution', $solution->solution_title.' '.$solution->tags, (int) $solution->id))->where('kind', 'solution');

        return [
            ...$about['questions']->take(self::EACH)->map(fn (Questions $q): array => self::answer($q))->values()->all(),
            ...$guides->take(self::EACH)->map(fn (array $g): array => ['kind' => self::GUIDE, 'title' => $g['title'], 'url' => $g['url']])->values()->all(),
            ...$about['processes']->take(self::EACH)->map(fn (ProcessTemplate $t): array => ['kind' => self::PROCESS, 'title' => $t->title, 'url' => LinkedContent::processUrl($t, $user)])->values()->all(),
            ['kind' => self::ASK, 'title' => 'Ask other businesses', 'url' => route('seek')],
        ];
    }

    /** @return Offer */
    private static function answer(Questions $question): array
    {
        return ['kind' => self::ANSWER, 'title' => $question->question, 'url' => route('questions.view', ['qid' => $question->id])];
    }
}
