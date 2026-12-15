<?php

namespace App\Services\Knowledge;

use App\Models\Answer;
use App\Models\Questions;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Questions in a business's field that no business has shared its experience on yet (market brief, owner 2026-12-15). The official
 * InfoDot account's answer does not count: a member's own experience is what the question is still missing. Questions a member asked
 * come before the library's, newest first. Only public questions are offered, never one asked by somebody in this business.
 */
class FieldQuestions
{
    /** @return list<string> the topic slugs for this business's categories, then the general ones */
    public function topics(Team $team): array
    {
        $map = (array) config('community.field_topics');
        $own = $team->categories()->pluck('slug')->flatMap(fn (string $slug) => $map[$slug] ?? [])->all();

        return array_values(array_unique([...$own, ...(array) config('community.every_business')]));
    }

    /** The name of the business's first category, to say whose field it is; null without one. */
    public function field(Team $team): ?string
    {
        return $team->categories()->orderBy('name')->value('name');
    }

    /** @return Collection<int, Questions> */
    public function for(Team $team, int $limit = 3): Collection
    {
        $official = User::query()->where('email', (string) config('knowledge.official.email'))->value('id');
        $people = $team->allUsers()->pluck('id')->all();

        return Questions::withoutGlobalScopes()
            ->where('visibility', Questions::VISIBILITY_PUBLIC)->whereNull('hidden_at')->whereNull('withdrawn_at')
            ->whereNotIn('user_id', $people)
            ->whereHas('topics', fn (Builder $q) => $q->whereIn('slug', $this->topics($team)))
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('answers')
                ->whereColumn('answers.question_id', 'questions.id')
                ->where('answers.status', Answer::PUBLISHED)
                ->whereNull('answers.hidden_at')
                ->whereNull('answers.deleted_at')
                ->when($official !== null, fn ($q) => $q->where('answers.user_id', '!=', $official)))
            ->when($official !== null, fn (Builder $q) => $q->orderByRaw('case when user_id = ? then 1 else 0 end', [$official]))
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'question', 'user_id']);
    }
}
