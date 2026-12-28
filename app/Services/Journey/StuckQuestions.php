<?php

namespace App\Services\Journey;

use App\Models\Answer;
use App\Models\ProcessRunStep;
use App\Models\Questions;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use App\Support\Knowledge\LinkedContent;
use App\Support\Related;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Business journey, Phase C4: "I'm stuck, ask other businesses". A step's button opens the ask form filled from the process and the step;
 * the person changes anything before posting, and the question remembers the step. Public by default (owner decision, 9 December 2026),
 * with the company's name never added; the person can keep it to the company. Behind the journey desk switch.
 */
class StuckQuestions
{
    public function __construct(private ProcessAccess $access) {}

    /** The step, when the journey desk is open and the person may see its run; otherwise null (and nothing is filled). */
    public function step(mixed $id, ?User $user): ?ProcessRunStep
    {
        if ($user === null || ! is_numeric($id) || ! app(JourneyDeskFeature::class)->available()) {
            return null;
        }

        $step = ProcessRunStep::with('run.process.team')->find((int) $id);
        $team = $step?->run?->process?->team;

        return $team !== null && $this->access->canViewRun($user, $step->run) ? $step : null;
    }

    /**
     * What the ask form starts with. Only the process and the step: never the company's name, people, figures or notes.
     *
     * @return array{question: string, description: string}
     */
    public function draft(ProcessRunStep $step): array
    {
        $process = $step->run->process->name;
        $lines = ['We are working through "'.$process.'" and are stuck on the step "'.$step->title.'".'];

        if ($step->instructions) {
            $lines[] = 'The step says: '.Str::limit(trim($step->instructions), 600);
        }

        $lines[] = 'What we tried:';
        $lines[] = 'Where we are stuck:';
        $lines[] = 'How have other businesses done this step?';

        return [
            'question' => Str::limit('How do other businesses handle "'.$step->title.'"?', 255, ''),
            'description' => implode("\n\n", $lines),
        ];
    }

    /**
     * Business navigation N3: answers the library already holds about this step, offered before the person asks other businesses. They come
     * from the public questions the library links to the process. A question is offered when its title shares a telling word with the step's
     * title and a second one with the step or the process, or a single word that is rare in the whole library, such as "probation". Better
     * nothing than an answer about something else.
     *
     * @return Collection<int, Questions>
     */
    public function written(ProcessRunStep $step, int $limit = 3): Collection
    {
        $template = $step->run->process->sourceTemplate;
        $wanted = self::telling($step->title);

        if ($template === null || $wanted === []) {
            return collect();
        }

        $subject = array_unique([...$wanted, ...self::telling($template->title)]);
        $questions = app(LinkedContent::class)->questionsAbout($template);
        $library = Questions::query()->withoutGlobalScopes()->whereNotNull('seed_key')->pluck('question')
            ->flatMap(fn (string $title): array => self::telling($title))->countBy();

        return $questions->map(function (Questions $q) use ($wanted, $subject, $library): array {
            $words = self::telling($q->question);
            $shared = array_intersect($words, $wanted);
            $rare = array_filter($shared, fn (string $word): bool => ($library[$word] ?? 0) <= self::RARE);

            return [
                'question' => $q,
                'offered' => $shared !== [] && ($rare !== [] || count(array_intersect($words, $subject)) >= 2),
                // A word many questions share says little, so a rare one counts for more.
                'score' => array_sum(array_map(fn (string $word): float => 1 / max(1, $library[$word] ?? 1), $shared)),
            ];
        })->where('offered', true)->sortByDesc('score')->take($limit)->pluck('question')->values();
    }

    /** A word in no more than this many of the library's questions is telling enough on its own. */
    private const RARE = 5;

    /** Words found in any business question or step, which say nothing about the subject. */
    private const PLAIN = ['start', 'business', 'businesses', 'keep', 'make', 'need', 'needs', 'work', 'write', 'record', 'send', 'month', 'every', 'people', 'small',
        'south', 'africa', 'must', 'open', 'right', 'other', 'before', 'after', 'they', 'them', 'sell', 'take', 'give', 'know', 'look', 'show', 'using', 'without', 'each'];

    /**
     * The telling words of a title, by their first five letters, so that "invoices" and "invoicing" are the same word.
     *
     * @return list<string>
     */
    private static function telling(string $title): array
    {
        return array_values(array_unique(array_map(fn (string $word): string => mb_substr($word, 0, 5), array_diff(Related::words($title, 30), self::PLAIN))));
    }

    /** @return Collection<int, Questions> the questions asked from this step that this person may read */
    public function asked(ProcessRunStep $step): Collection
    {
        return Questions::where('process_run_step_id', $step->id)->latest('id')->limit(5)
            ->select(['id', 'question', 'status', 'visibility', 'team_id'])->withCount(['answers as answers_out' => fn ($q) => $q->where('answers.status', Answer::PUBLISHED)])->get();
    }

    /** Where a question asked from a step stands, in words. */
    public static function standing(Questions $question): string
    {
        $answers = (int) $question->getAttribute('answers_out');

        return match (true) {
            (int) $question->status === 1 => 'Solved',
            $answers > 0 => $answers.' '.Str::plural('answer', $answers).' to read',
            default => 'No answer yet',
        };
    }
}
