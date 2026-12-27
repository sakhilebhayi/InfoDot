<?php

namespace App\Support\Knowledge;

use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Topic;
use App\Services\Demo\DemoRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a signed-out visitor (or a search engine) is shown by topic. Owner, 2026-12-15 ("build topic pages"): the topic
 * pages open to everyone so the public library can be found and browsed by subject.
 *
 * The rule is written out here and never left to the visibility scopes, which also let a signed-in person see their
 * own: only work shared with everyone, not hidden, not withdrawn and not a demonstration item (R-49) is listed. It is
 * the same rule the sitemap uses.
 */
final class PublicTopics
{
    /**
     * A plain description for the library's topics, used while a topic has none of its own. A moderator's description
     * always wins.
     */
    private const SUMMARIES = [
        'legal-and-compliance' => 'The laws, licences and rules that apply to a South African small business, and how to stay on the right side of them.',
        'registering-and-complying' => 'Registering with CIPC, SARS and the other bodies a business deals with, and keeping those registrations in order.',
        'starting-a-business' => 'Turning an idea into a business in South Africa: the first decisions, the paperwork and the early money questions.',
        'running-the-business' => 'The day to day of running a small business: suppliers, stock, premises, insurance and keeping things moving.',
        'customers-and-sales' => 'Finding customers, selling to them, getting paid and handling complaints.',
        'money-and-cash-flow' => 'Cash flow, bank accounts, credit, getting paid on time and what to do when money is tight.',
        'people-and-teams' => 'Hiring, contracts, pay, leave and working well with the people in your business.',
        'financial-management' => 'Bookkeeping, tax, VAT, budgets and the numbers a business owner needs to understand.',
        'planning-and-strategy' => 'Business plans, goals, growth decisions and planning for what comes next.',
        'getting-a-business-started' => 'The first practical steps of setting up: the name, the structure, the premises and the basics before you open.',
        'revenue-generation' => 'Ways to bring money in: products, services, sales channels, tenders and new markets.',
        'pricing' => 'Working out what to charge: costs, margins, discounts and price increases.',
        'technology-and-tools' => 'Software, websites, payments, data and the tools that help a small business run.',
        'validating-a-business-opportunity' => 'Testing whether an idea will work before you spend money on it.',
        'finding-a-business-idea' => 'Where business ideas come from, and how to choose one that suits you.',
    ];

    public function __construct(private readonly DemoRegistry $demo) {}

    public static function summary(Topic $topic): string
    {
        $own = trim((string) $topic->description);
        // The one-line note the journey set seeds (config/journey.php "knowledge") is a label, not a description: the library's
        // fuller summary replaces it until a moderator writes one of their own.
        $seeded = (string) config('journey.knowledge.'.$topic->slug.'.about', '');

        if ($own !== '' && ($own !== $seeded || ! isset(self::SUMMARIES[$topic->slug]))) {
            return $own;
        }

        return self::SUMMARIES[$topic->slug] ?? 'Questions and answers about '.mb_strtolower($topic->name).' for South African businesses.';
    }

    /** @return Builder<Questions> */
    public function questions(?Topic $topic = null): Builder
    {
        return $this->open(Questions::withoutGlobalScopes(), Questions::class, $topic, 'question_topic', 'question_id');
    }

    /** @return Builder<Solutions> */
    public function solutions(?Topic $topic = null): Builder
    {
        return $this->open(Solutions::withoutGlobalScopes(), Solutions::class, $topic, 'solution_topic', 'solution_id');
    }

    /**
     * Every active topic with something a visitor can open, the busiest first, with its counts. A retired topic (`active` off: new
     * content may no longer choose it) keeps its page, as it does for members, so links to it still work; it is only not listed.
     *
     * @return Collection<int, array{topic: Topic, questions: int, solutions: int}>
     */
    public function listed(): Collection
    {
        $questions = $this->counts($this->questions(), 'questions', 'question_topic', 'question_id');
        $solutions = $this->counts($this->solutions(), 'solutions', 'solution_topic', 'solution_id');

        return Topic::active()->ordered()->get()
            ->map(fn (Topic $topic) => [
                'topic' => $topic,
                'questions' => (int) ($questions[$topic->id] ?? 0),
                'solutions' => (int) ($solutions[$topic->id] ?? 0),
            ])
            ->filter(fn (array $row) => $row['questions'] + $row['solutions'] > 0)
            ->sortByDesc(fn (array $row) => $row['questions'] + $row['solutions'])
            ->values();
    }

    /**
     * The questions, solutions and business processes the library names beside a question (its "related", "solutions" and
     * "processes" lists), then, to fill up, other public questions under the same first topic. Only what a visitor can open:
     * a process only once it is published (its public page, #675). With $fill off, only what the library names.
     *
     * @return array{questions: Collection<int, Questions>, solutions: Collection<int, Solutions>, processes: Collection<int, ProcessTemplate>}
     */
    public function besides(Questions $question, int $limit = 6, bool $fill = true): array
    {
        $library = is_array($question->library) ? $question->library : [];
        $relatedKeys = array_values(array_filter((array) ($library['related'] ?? []), 'is_string'));
        $solutionKeys = array_values(array_filter((array) ($library['solutions'] ?? []), 'is_string'));
        $processKeys = array_values(array_filter((array) ($library['processes'] ?? []), 'is_string'));

        $questions = $relatedKeys === [] ? collect() : $this->questions()->whereIn('questions.seed_key', $relatedKeys)
            ->where('questions.id', '!=', $question->id)->get(['questions.id', 'questions.question', 'questions.seed_key'])
            ->sortBy(fn (Questions $q) => array_search($q->seed_key, $relatedKeys, true))->values();

        $first = $question->topics->sortBy(['sort_order', 'id'])->first();
        if ($fill && $questions->count() < $limit && $first instanceof Topic) {
            $more = $this->questions($first)->where('questions.id', '!=', $question->id)
                ->whereNotIn('questions.id', $questions->pluck('id'))
                ->orderByRaw('case when questions.id > ? then 0 else 1 end', [$question->id])->orderBy('questions.id')
                ->limit($limit - $questions->count())->get(['questions.id', 'questions.question']);
            $questions = $questions->concat($more);
        }

        $solutions = $solutionKeys === [] ? collect() : $this->solutions()->whereIn('solutions.seed_key', $solutionKeys)
            ->get(['solutions.id', 'solutions.solution_title', 'solutions.seed_key'])
            ->sortBy(fn (Solutions $s) => array_search($s->seed_key, $solutionKeys, true))->values();

        $processes = $processKeys === [] ? collect() : ProcessTemplate::published()->whereIn('slug', $processKeys)->get(['id', 'slug', 'title'])
            ->sortBy(fn (ProcessTemplate $p) => array_search($p->slug, $processKeys, true))->values();

        return ['questions' => $questions->take($limit)->values(), 'solutions' => $solutions, 'processes' => $processes];
    }

    /**
     * @template TModel of Questions|Solutions
     *
     * @param  Builder<TModel>  $query
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    private function open(Builder $query, string $model, ?Topic $topic, string $pivot, string $key): Builder
    {
        $table = $query->getModel()->getTable();
        $query->select($table.'.*')
            ->where($table.'.visibility', $model::VISIBILITY_PUBLIC)
            ->whereNull($table.'.hidden_at')
            ->whereNull($table.'.withdrawn_at');

        $demo = $this->demo->ids($model);
        if ($demo !== []) {
            $query->whereNotIn($table.'.id', $demo);
        }

        if ($topic !== null) {
            $query->whereIn($table.'.id', fn ($sub) => $sub->select($key)->from($pivot)->where('topic_id', $topic->id));
        }

        return $query;
    }

    /**
     * @template TModel of Questions|Solutions
     *
     * @param  Builder<TModel>  $open  the public items of one kind
     * @return array<int, int>
     */
    private function counts(Builder $open, string $table, string $pivot, string $key): array
    {
        return $open
            ->join($pivot, $pivot.'.'.$key, '=', $table.'.id')
            ->reorder()->select(DB::raw($pivot.'.topic_id as topic_id'), DB::raw('count(*) as n'))
            ->groupBy($pivot.'.topic_id')
            ->pluck('n', 'topic_id')->map(fn ($n) => (int) $n)->all();
    }
}
