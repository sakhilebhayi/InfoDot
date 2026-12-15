<?php

namespace App\Support;

use App\Models\Questions;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * "Browse public answers" with no words typed: the business knowledge centre (owner brief 2026-12-13, section 7).
 *
 * It lists only InfoDot's researched library, the official questions that carry a seed_key and are shared with
 * everyone, so every visitor sees the same page and it can be cached for a few minutes. "Most read" rests on the
 * questions' own view counts and appears only once enough reading has been counted to rank honestly.
 */
class KnowledgeCentre
{
    /** The stages a library question is written for, in the order a business meets them. */
    public const STAGES = [
        'starting' => 'Starting a business',
        'running' => 'Running a business',
        'growing' => 'Growing a business',
    ];

    /** "Most read" is shown once the most-read question has at least this many views and enough questions have any. */
    public const MOST_READ_FLOOR = 20;

    public const MOST_READ_MIN_ROWS = 5;

    private const CACHE_KEY = 'knowledge-centre.v1';

    private const CACHE_SECONDS = 600;

    /**
     * @return array{
     *     total: int,
     *     stages: list<array{key: string, label: string, total: int, questions: Collection<int, Questions>}>,
     *     topics: Collection<int, Topic>,
     *     recent: Collection<int, Questions>,
     *     mostRead: Collection<int, Questions>,
     * }
     */
    public function data(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => $this->build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The researched library: official, public, not hidden.
     *
     * @return Builder<Questions>
     */
    public static function library(): Builder
    {
        return Questions::withoutGlobalScopes()->openToAll()->whereNotNull('questions.seed_key');
    }

    /**
     * @return array{
     *     total: int,
     *     stages: list<array{key: string, label: string, total: int, questions: Collection<int, Questions>}>,
     *     topics: Collection<int, Topic>,
     *     recent: Collection<int, Questions>,
     *     mostRead: Collection<int, Questions>,
     * }
     */
    private function build(): array
    {
        $columns = ['questions.id', 'questions.question', 'questions.library', 'questions.views', 'questions.created_at', 'questions.team_id'];

        $stages = [];
        foreach (self::STAGES as $key => $label) {
            $inStage = fn (): Builder => self::library()->where('questions.library->audience', $key);
            $stages[] = [
                'key' => $key,
                'label' => $label,
                'total' => $inStage()->count(),
                // The most read first once reading is counted; until then the newest.
                'questions' => $inStage()->orderByDesc('questions.views')->orderByDesc('questions.id')->with('team:id,code')->limit(5)->get($columns),
            ];
        }

        $mostRead = self::library()->with('team:id,code')->where('questions.views', '>', 0)->orderByDesc('questions.views')->orderByDesc('questions.id')->limit(8)->get($columns);
        if ($mostRead->count() < self::MOST_READ_MIN_ROWS || (int) $mostRead->first()?->getAttribute('views') < self::MOST_READ_FLOOR) {
            $mostRead = new Collection;
        }

        $topics = Topic::active()->ordered()
            ->withCount(['questions as library_count' => fn (Builder $query) => $query->withoutGlobalScopes()
                ->where('questions.visibility', Questions::VISIBILITY_PUBLIC)->whereNull('questions.hidden_at')->whereNotNull('questions.seed_key')])
            ->get()
            ->filter(fn (Topic $topic): bool => (int) $topic->getAttribute('library_count') > 0)
            ->values();

        return [
            'total' => self::library()->count(),
            'stages' => $stages,
            'topics' => $topics,
            'recent' => self::library()->with(['topics:id,name,slug', 'team:id,code'])->orderByDesc('questions.id')->limit(8)->get($columns),
            'mostRead' => $mostRead,
        ];
    }
}
