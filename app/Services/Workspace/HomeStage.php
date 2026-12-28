<?php

namespace App\Services\Workspace;

use App\Models\JourneySetting;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyFacts;
use App\Services\Week\UsualWeek;
use Illuminate\Support\Carbon;

/**
 * Guided onboarding G6 (owner decision, 2026-12-27): which homepage a business gets. One page, three stages:
 *
 * - people: two or more people have joined the business on InfoDot.
 * - skill: the business itself said it is an idea or just starting, and nothing it said points further.
 * - next: everybody else, so a business that has told us little is never treated as a beginner.
 *
 * The page moves forward by itself, says so once, and never moves back by itself. The owner and administrators may choose another view, the
 * whole office included; that holds for everyone who manages the business. A member of a business with people always has their own work.
 */
class HomeStage
{
    public const SKILL = 'skill';

    public const NEXT = 'next';

    public const PEOPLE = 'people';

    public const OFFICE = 'office';

    /** @var array<string, string> what each view is called, in the order a business grows */
    public const VIEWS = [
        self::SKILL => 'Starting from a skill',
        self::NEXT => 'What to do next',
        self::PEOPLE => 'Working with other people',
        self::OFFICE => 'The whole office',
    ];

    /** @var array<string, array{label: string, eg: string}> how a business works, which shapes its panel */
    public const WAYS = [
        'visits' => ['label' => 'We go to customers', 'eg' => 'Plumbing, cleaning, building, photography'],
        'appointments' => ['label' => 'Customers book a time', 'eg' => 'Hair salon, workshop, lessons'],
        'counter' => ['label' => 'We sell over the counter or online', 'eg' => 'Shop, spaza, bakery, takeaway'],
        'projects' => ['label' => 'We work on client projects', 'eg' => 'Design, consulting, accounting, web'],
    ];

    /** The day this homepage opened. A business made since then never had another one, so it is not told that its page changed. */
    public const OPENED = '2026-12-28';

    public function __construct(private JourneyFacts $facts) {}

    /**
     * The view to show, and what to say about it. Only somebody who manages the business moves it forward by looking.
     *
     * @return array{view: string, stage: string, chosen: bool, notice: ?string, before: ?string, works: ?string}
     */
    public function for(Team $team, int $people, bool $manages): array
    {
        $settings = JourneySetting::firstOrNew(['team_id' => $team->id]);
        // What the business said comes first; its kind of business answers while it has not.
        $works = $settings->works ?? UsualWeek::usualWay($team);
        $reached = $this->furthest($settings->home_stage, $this->measure($team, $people));

        if (! $manages) {
            return ['view' => self::PEOPLE, 'stage' => $reached, 'chosen' => false, 'notice' => null, 'before' => null, 'works' => $works];
        }

        $told = $settings->home_told ?? ($team->created_at?->gte(Carbon::parse(self::OPENED)) ? $reached : null);

        if ($settings->home_stage !== $reached || $settings->home_told !== $told) {
            JourneySetting::updateOrCreate(['team_id' => $team->id], ['home_stage' => $reached, 'home_told' => $told]);
        }

        $moved = $told !== null && $told !== $reached;
        $chosen = $settings->home_view !== null && isset(self::VIEWS[$settings->home_view]) ? $settings->home_view : null;

        return [
            'view' => $chosen ?? $reached,
            'stage' => $reached,
            'chosen' => $chosen !== null,
            'notice' => match (true) {
                $told === null => 'new',
                $moved => 'moved',
                default => null,
            },
            'before' => $told,
            'works' => $works,
        ];
    }

    /** What the business's own answers say today. Something it has not told us never counts as a sign that it is starting. */
    public function measure(Team $team, int $people): string
    {
        if ($people > 1) {
            return self::PEOPLE;
        }

        $facts = $this->facts->for($team);
        $starting = in_array($facts['stage'], ['idea', 'starting'], true)
            && $facts['registered'] !== true && (int) $facts['employees'] < 1 && $facts['employs'] !== JourneySetting::YES
            && in_array($facts['size'], [null, 'solo'], true);

        return $starting ? self::SKILL : self::NEXT;
    }

    /** Null follows the business again. */
    public function choose(Team $team, User $user, ?string $view): void
    {
        $settings = JourneySetting::firstOrNew(['team_id' => $team->id]);
        $settings->forceFill(['home_view' => $view, 'home_told' => $settings->home_stage, 'updated_by' => $user->id])->save();
    }

    public function told(Team $team): void
    {
        JourneySetting::where('team_id', $team->id)->whereNotNull('home_stage')->get()->each(fn (JourneySetting $s) => $s->forceFill(['home_told' => $s->home_stage])->save());
    }

    public function setWay(Team $team, User $user, string $way): void
    {
        JourneySetting::updateOrCreate(['team_id' => $team->id], ['works' => $way, 'updated_by' => $user->id]);
    }

    private function furthest(?string $before, string $now): string
    {
        $order = array_flip([self::SKILL, self::NEXT, self::PEOPLE]);

        return $before !== null && isset($order[$before]) && $order[$before] > $order[$now] ? $before : $now;
    }
}
