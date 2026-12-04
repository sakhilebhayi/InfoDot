<?php

namespace App\Services\Journey;

use App\Models\SavedSolution;
use App\Models\Topic;
use App\Models\User;
use App\Support\GettingStarted;
use App\Support\Knowledge\TopicStats;

/**
 * Puts the 14 journey knowledge categories in the order that suits one person: first those that answer a challenge they named, then those that fit
 * their business stage, then the rest. Each category is an InfoDot topic; the count shown is the public count of solutions under it today, which
 * may be zero (and is then said plainly).
 */
final class JourneyKnowledge
{
    /**
     * @return list<array{slug: string, name: string, about: string, solutions: int, why: ?string, topic: Topic}>
     */
    public static function for(User $user): array
    {
        $profile = GettingStarted::managedBusiness($user)?->profile()->first();
        $stage = $profile?->stage;
        $challenges = (array) ($profile->challenges ?? []);
        $topics = Topic::active()->whereIn('slug', array_keys(config('journey.knowledge')))->get()->keyBy('slug');
        $counts = TopicStats::publicCounts();
        $labels = config('journey.challenges');
        $rows = [];

        foreach (config('journey.knowledge') as $slug => $meta) {
            $topic = $topics->get($slug);
            if ($topic === null) {
                continue;
            }

            $hit = array_values(array_intersect($challenges, $meta['challenges']));
            $fits = $stage !== null && in_array($stage, $meta['stages'], true);
            $why = $hit !== [] ? 'You named: '.mb_strtolower((string) $labels[$hit[0]]) : ($fits ? 'Suits your stage' : null);

            $rows[] = [
                'slug' => $slug, 'name' => $meta['name'], 'about' => $meta['about'],
                'solutions' => (int) ($counts->get($topic->id)['solutions'] ?? 0), 'why' => $why, 'topic' => $topic,
                '_rank' => $hit !== [] ? 0 : ($fits ? 1 : 2),
            ];
        }

        usort($rows, fn ($a, $b) => [$a['_rank'], array_search($a['slug'], array_keys(config('journey.knowledge')))] <=> [$b['_rank'], array_search($b['slug'], array_keys(config('journey.knowledge')))]);

        return array_map(function ($r) {
            unset($r['_rank']);

            return $r;
        }, $rows);
    }

    /** The saved solutions of one person, newest first, with the ones not yet done before the done ones. */
    public static function saved(User $user)
    {
        return SavedSolution::query()->where('user_id', $user->id)->with('solution')
            ->orderByRaw("case status when 'saved' then 0 else 1 end")->latest('updated_at')->get()
            ->filter(fn (SavedSolution $s) => $s->solution !== null)->values();
    }
}
