<?php

namespace App\Services\Journey;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Services\Onboarding\Joining;
use App\Support\Industry;
use App\Support\SentenceStart;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Business journey, Phase D: the library processes to recommend to a business, from the rules in config/process_recommendations.php. Each
 * one says why, in a sentence built from the same facts its rule tested, and is ranked do first, can wait or later.
 *
 * Only what the business said about itself is read (its discovery answers and profile, whether it employs people, the platforms it holds),
 * and only processes still to do are recommended: one it has adopted, says it already has, or has set aside is never shown. A fact the
 * business has not given is never guessed: a rule that needs it waits, and the business is asked for that fact instead.
 */
class ProcessRecommendations
{
    /** How each stage reads after "is". */
    private const STAGE_WORDS = ['idea' => 'still an idea', 'starting' => 'just starting', 'running' => 'up and running', 'growing' => 'growing', 'established' => 'established'];

    public function __construct(private JourneyDesk $desk, private JourneyFacts $facts) {}

    /**
     * What InfoDot knows about the business, each fact null while the business has not said (JourneyFacts).
     *
     * @return array<string, mixed>
     */
    public function facts(Team $team): array
    {
        return $this->facts->for($team);
    }

    /**
     * What to start on for the help this business asked for: the first of its challenges, in the order it gave them, that a rule answers with
     * a process it has nothing for yet. Null when it asked for nothing, or when what it asked for is under way or in place.
     *
     * @param  ProcessTemplate|null  $besides  a process already shown to them, so another answer is looked for
     * @return array{template: ProcessTemplate, reason: string}|null
     */
    public function asked(Team $team, ?ProcessTemplate $besides = null): ?array
    {
        $facts = $this->facts($team);
        $rules = collect((array) config('process_recommendations.rules', []));
        $answers = collect((array) ($facts['challenges'] ?? []))
            ->flatMap(fn (string $challenge) => $rules->filter(fn (array $rule): bool => in_array($challenge, (array) ($rule['when']['challenges'] ?? []), true)))
            ->filter(fn (array $rule): bool => $this->holds((array) $rule['when'], $facts) === true)
            ->unique('process')->keyBy('process');

        if ($answers->isEmpty()) {
            return null;
        }

        $order = array_flip($answers->keys()->all());
        $templates = ProcessTemplate::published()->whereIn('slug', $answers->keys())->get()->sortBy(fn (ProcessTemplate $t): int => $order[$t->slug])->values()->toBase();
        $template = $this->desk->stillToDo($team, $templates)->first(fn (ProcessTemplate $t): bool => $t->id !== $besides?->id);

        return $template === null ? null : ['template' => $template, 'reason' => $this->sentence((string) $answers[$template->slug]['reason'], $team, $facts)];
    }

    /**
     * The recommendations for this business, do first before can wait before later, and the questions that would let more rules decide.
     *
     * @return array{items: list<array{template: ProcessTemplate, level: int, priority: string, priority_label: string, reason: string, url: string}>, questions: list<array{fact: string, ask: string, where: string, for: list<string>, for_words: string}>}
     */
    public function for(Team $team): array
    {
        $none = ['items' => [], 'questions' => []];

        if (! $team->exists || $team->personal_team) {
            return $none;
        }

        $todo = $this->todo($team);

        if ($todo === []) {
            return $none;
        }

        $facts = $this->facts($team);
        $priorities = (array) config('process_recommendations.priorities', []);
        $found = [];
        $asks = [];

        foreach ((array) config('process_recommendations.rules', []) as $rule) {
            $slug = (string) ($rule['process'] ?? '');
            $priority = (string) ($rule['priority'] ?? '');

            // A rule with no reason to give is not a rule: it neither shows nor takes the process from a later one.
            if (! isset($todo[$slug]) || isset($found[$slug]) || ! isset($priorities[$priority]) || trim((string) ($rule['reason'] ?? '')) === '') {
                continue;
            }

            $verdict = $this->holds((array) ($rule['when'] ?? []), $facts);

            if ($verdict === true) {
                $found[$slug] = [
                    'template' => $todo[$slug]['template'],
                    'level' => $todo[$slug]['level'],
                    'priority' => $priority,
                    'priority_label' => (string) $priorities[$priority],
                    'reason' => $this->sentence((string) ($rule['reason'] ?? ''), $team, $facts),
                    'url' => route('business.processes.template', [$team, $todo[$slug]['template']]),
                ];
            } elseif (is_array($verdict)) {
                foreach ($verdict as $fact) {
                    $asks[$fact][$slug] = $todo[$slug]['template']->title;
                }
            }
        }

        $order = array_flip(array_keys($priorities));
        $items = collect($found)->filter(fn (array $r) => $r['reason'] !== '')
            ->sortBy(fn (array $r) => [$order[$r['priority']], $r['level']])
            ->take(max(0, (int) config('process_recommendations.limit', 8)))->values()->all();

        $questions = $this->questions($asks, $found);

        return ['items' => $items, 'questions' => $questions];
    }

    /**
     * Whether every condition of a rule holds: true, false, or the list of facts still to be given when every condition that could be
     * decided holds. A rule with no condition, or with a condition this class does not know, never fires: a recommendation must rest on
     * a fact.
     *
     * @param  array<string, mixed>  $when
     * @param  array<string, mixed>  $facts
     * @return bool|list<string>
     */
    public function holds(array $when, array $facts): bool|array
    {
        return $when === [] ? false : $this->facts->holds($when, $facts);
    }

    /**
     * Every library process this business can see that is still to do, by slug, with its level.
     *
     * @return array<string, array{template: mixed, level: int}>
     */
    private function todo(Team $team): array
    {
        $todo = [];
        foreach ($this->desk->levelItems($team) as $n => ['items' => $items]) {
            foreach ($items->where('state', 'todo') as $item) {
                $todo[$item['template']->slug] = ['template' => $item['template'], 'level' => (int) $n];
            }
        }

        return $todo;
    }

    /**
     * The questions worth asking: only for processes not already recommended by another rule, the ones that decide most
     * processes first, up to the configured number.
     *
     * @param  array<string, array<string, string>>  $asks
     * @param  array<string, mixed>  $found
     * @return list<array<string, mixed>>
     */
    private function questions(array $asks, array $found): array
    {
        return collect($asks)
            ->map(fn (array $titles, string $fact) => array_values(array_diff_key($titles, $found)))
            ->filter(fn (array $titles, string $fact) => $titles !== [] && isset(config('process_recommendations.questions')[$fact]))
            ->sortByDesc(fn (array $titles) => count($titles))
            ->take(max(0, (int) config('process_recommendations.question_limit', 3)))
            ->map(fn (array $titles, string $fact) => ['fact' => $fact, 'ask' => (string) config("process_recommendations.questions.{$fact}.ask"),
                'where' => (string) config("process_recommendations.questions.{$fact}.where"), 'for' => $titles, 'for_words' => $this->titles($titles)])
            ->values()->all();
    }

    /**
     * The processes a question decides, for a sentence: up to three by name, then how many more.
     *
     * @param  list<string>  $titles
     */
    private function titles(array $titles): string
    {
        $named = array_map(fn (string $t) => SentenceStart::lower($t), array_slice($titles, 0, 3));
        $more = count($titles) - count($named);

        return $more > 0 ? implode(', ', $named).' and '.$more.' more' : Arr::join($named, ', ', ' and ');
    }

    /** @param  array<string, mixed>  $facts */
    private function sentence(string $template, Team $team, array $facts): string
    {
        $employees = (int) ($facts['employees'] ?? 0);
        $replace = [
            ':company' => $team->name === Joining::NO_NAME ? 'your business' : (string) $team->name,
            ':industry' => mb_strtolower((string) (Industry::options()[$facts['industry'] ?? ''] ?? '')),
            ':stage' => self::STAGE_WORDS[$facts['stage'] ?? ''] ?? '',
            ':offering' => JourneyFacts::OFFERING_WORDS[$facts['offering'] ?? ''] ?? '',
            ':model' => mb_strtolower((string) (config('journey.business_models')[$facts['model'] ?? ''] ?? '')),
            ':size' => mb_strtolower((string) (config('onboarding.size_bands')[$facts['size'] ?? ''] ?? '')),
            ':employees' => $employees.' '.Str::plural('person', $employees),
        ];

        // Longest names first, so no name is cut short by a shorter one.
        uksort($replace, fn ($a, $b) => strlen($b) <=> strlen($a));

        return trim(strtr($template, $replace));
    }
}
