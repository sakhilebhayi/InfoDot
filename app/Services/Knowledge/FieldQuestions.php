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
 * InfoDot account's answer does not count: a member's own experience is what the question is still missing. Only public questions are
 * offered, never one asked by somebody in this business.
 *
 * Order (owner 2026-12-15, after the first invitation matched maize milling to a software company): questions in the business's own
 * industry topics come first, the general topics only fill the rest. Within each, questions a member asked come first, then the
 * library's oldest, which are the everyday ones; the newer library questions are guides to starting one kind of business. Compliance
 * topics and those start-up guides are left out unless the business's own industry covers them. InfoDot keeps no view counts, so
 * "most read" cannot be used.
 */
class FieldQuestions
{
    /** @return list<string> the topic slugs of this business's own categories, in the map's order of priority */
    public function ownTopics(Team $team): array
    {
        $map = (array) config('community.field_topics');

        return array_values(array_unique($team->categories()->orderBy('name')->pluck('slug')->flatMap(fn (string $slug) => $map[$slug] ?? [])->all()));
    }

    /** @return list<string> the topic slugs for this business's categories, then the general ones */
    public function topics(Team $team): array
    {
        return array_values(array_unique([...$this->ownTopics($team), ...(array) config('community.every_business')]));
    }

    /** The name of the business's first category, to say whose field it is; null without one. */
    public function field(Team $team): ?string
    {
        return $team->categories()->orderBy('name')->value('name');
    }

    /** @return Collection<int, Questions> */
    public function for(Team $team, int $limit = 3): Collection
    {
        $own = $this->ownTopics($team);
        $general = array_values(array_diff((array) config('community.every_business'), $own));
        $specialist = array_values(array_diff((array) config('community.specialist_topics'), $own));

        $found = $own === [] ? collect() : $this->query($team, $own, $specialist)->limit($limit)->get(['id', 'question', 'user_id']);
        if ($found->count() < $limit && $general !== []) {
            $found = $found->concat($this->query($team, $general, $specialist)->whereNotIn('id', $found->pluck('id'))
                ->limit($limit - $found->count())->get(['id', 'question', 'user_id']));
        }

        return $found->values();
    }

    /**
     * @param  list<string>  $topics
     * @param  list<string>  $specialist
     * @return Builder<Questions>
     */
    private function query(Team $team, array $topics, array $specialist): Builder
    {
        $official = User::query()->where('email', (string) config('knowledge.official.email'))->value('id');
        // Not allUsers(): it fails on a business whose owner account is gone.
        $people = array_values(array_filter([...$team->users()->pluck('users.id')->all(), $team->user_id]));

        return Questions::withoutGlobalScopes()
            ->where('visibility', Questions::VISIBILITY_PUBLIC)->whereNull('hidden_at')->whereNull('withdrawn_at')
            ->whereNotIn('user_id', $people)
            ->whereHas('topics', fn (Builder $q) => $q->whereIn('slug', $topics))
            ->when($specialist !== [], fn (Builder $q) => $q->whereDoesntHave('topics', fn (Builder $t) => $t->whereIn('slug', $specialist)))
            // The library's guides to starting one kind of business ("How do I start a ... that makes ...") suit one trade only.
            ->when($official !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('user_id', '!=', $official)
                ->orWhere('question', 'not like', 'How do I start a %')))
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('answers')
                ->whereColumn('answers.question_id', 'questions.id')
                ->where('answers.status', Answer::PUBLISHED)
                ->whereNull('answers.hidden_at')
                ->whereNull('answers.deleted_at')
                ->when($official !== null, fn ($q) => $q->where('answers.user_id', '!=', $official)))
            ->when($official !== null, fn (Builder $q) => $q->orderByRaw('case when user_id = ? then 1 else 0 end', [$official]))
            ->orderBy('id');
    }
}
