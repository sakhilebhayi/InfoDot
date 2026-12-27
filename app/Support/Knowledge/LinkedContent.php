<?php

namespace App\Support\Knowledge;

use App\Models\ContentLink;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\PlatformAccess;
use App\Support\Processes\PlatformActions;
use Illuminate\Support\Collection;

/**
 * Business navigation N1: the questions, guides, business processes and Dot platforms the library itself connects, for the pages a signed-in
 * person reads. A visitor has seen a question's links since the topic pages opened (PublicTopics::besides); these are the same links, and
 * the same links read the other way, from the record of links (N2): from a guide or a process back to the questions that name it.
 *
 * Only what the library states is used, never word matching, and only what everyone may open: a process still in review, a guide not yet
 * published and a company's own item never appear.
 */
final class LinkedContent
{
    /** At most this many of each kind on one page. */
    public const LIMIT = 4;

    public function __construct(private readonly PublicTopics $public) {}

    /**
     * @return array{processes: Collection<int, ProcessTemplate>, solutions: Collection<int, Solutions>, questions: Collection<int, Questions>, platforms: list<string>}
     */
    public function question(Questions $question): array
    {
        $named = $this->public->besides($question, self::LIMIT, fill: false);

        return [
            'processes' => $named['processes']->take(self::LIMIT),
            'solutions' => $named['solutions']->take(self::LIMIT),
            'questions' => $named['questions'],
            'platforms' => array_slice(self::platformKeys((array) ($question->library['platforms'] ?? [])), 0, self::LIMIT),
        ];
    }

    /** @return array{processes: Collection<int, ProcessTemplate>, questions: Collection<int, Questions>} */
    public function solution(Solutions $solution): array
    {
        $key = (string) $solution->getAttribute('seed_key');

        if ($key === '') {
            return ['processes' => collect(), 'questions' => collect()];
        }

        return [
            'processes' => ProcessTemplate::published()
                ->whereIn('slug', ContentLink::query()->stands()->where(['from_type' => ContentLink::GUIDE, 'from_key' => $key, 'relation' => ContentLink::SUPPORTS])->select('to_key'))
                ->orderBy('id')->limit(self::LIMIT)->get(['id', 'slug', 'title'])->toBase(),
            'questions' => $this->naming(ContentLink::GUIDE, $key),
        ];
    }

    /** @return array{solutions: Collection<int, Solutions>, questions: Collection<int, Questions>} */
    public function process(ProcessTemplate $template): array
    {
        $guides = self::guideKeys($template);

        return [
            'solutions' => $guides === [] ? collect() : $this->public->solutions()->whereIn('solutions.seed_key', $guides)
                ->get(['solutions.id', 'solutions.solution_title', 'solutions.seed_key'])
                ->sortBy(fn (Solutions $s) => array_search($s->getAttribute('seed_key'), $guides, true))->take(self::LIMIT)->values(),
            'questions' => $this->naming(ContentLink::PROCESS, $template->slug),
        ];
    }

    /** @return Collection<int, Questions> every public question the library links to this process */
    public function questionsAbout(ProcessTemplate $template): Collection
    {
        return $this->naming(ContentLink::PROCESS, $template->slug, null);
    }

    /** Where a process opens: inside the business this person works in, where it can be used, otherwise its public page. */
    public static function processUrl(ProcessTemplate $template, ?User $user): string
    {
        $team = self::business($user);

        return $team !== null ? route('business.processes.template', [$team, $template]) : route('process-library.show', $template);
    }

    /**
     * Each platform's name and where it opens for this person: the platform itself when their business may use it, otherwise its page in the
     * catalogue, which says how to switch it on.
     *
     * @param  list<string>  $keys
     * @return list<array{name: string, url: string, held: bool}>
     */
    public static function platformLinks(array $keys, User $user): array
    {
        $team = self::business($user);

        return array_map(function (string $key) use ($user, $team): array {
            $held = $team !== null && ! app(PlatformAccess::class)->decideFor($user, $team, $key)->refused();

            return [
                'name' => PlatformActions::platformName($key),
                'url' => $held ? route('platform.launch', ['platform' => $key, 'company' => $team->uuid]) : route('platforms.show', $key),
                'held' => $held,
            ];
        }, $keys);
    }

    /**
     * The library entries a process was drafted from, by key. The file names one or more, with their folder: "stage-1/a, stage-2/b".
     *
     * @return list<string>
     */
    public static function guideKeys(ProcessTemplate $template): array
    {
        return array_values(array_filter(array_map(fn (string $path): string => basename(trim($path)), explode(',', (string) $template->getAttribute('based_on')))));
    }

    /**
     * Public questions whose library details name this key, those that name it first before those that mention it further down.
     *
     * @return Collection<int, Questions>
     */
    private function naming(string $type, string $key, ?int $limit = self::LIMIT): Collection
    {
        return $this->public->questions()
            ->join('content_links', fn ($join) => $join->on('content_links.from_key', '=', 'questions.seed_key')
                ->where(['content_links.from_type' => ContentLink::QUESTION, 'content_links.relation' => ContentLink::ANSWERS, 'content_links.to_type' => $type, 'content_links.to_key' => $key])
                ->whereNull('content_links.removed_at'))
            ->orderBy('content_links.position')->orderBy('questions.id')->when($limit !== null, fn ($q) => $q->limit($limit))->get(['questions.id', 'questions.question'])->toBase();
    }

    /**
     * @param  array<mixed>  $names  as the library writes them: "Dot.Files"
     * @return list<string>
     */
    public static function platformKeys(array $names): array
    {
        $keys = [];
        foreach ((array) config('ecosystem.platforms', []) as $key => $platform) {
            if (($platform['active'] ?? false) && in_array($platform['name'] ?? null, $names, true)) {
                $keys[array_search($platform['name'], $names, true)] = (string) $key;
            }
        }
        ksort($keys);

        return array_values($keys);
    }

    private static function business(?User $user): ?Team
    {
        /** @var Team|null $team */
        $team = $user?->currentTeam;

        return $team !== null && ! $team->personal_team ? $team : null;
    }
}
