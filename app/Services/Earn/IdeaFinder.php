<?php

namespace App\Services\Earn;

use App\Models\BusinessPack;
use App\Models\IdeaFinderResult;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The idea finder (R-76 P2): a short questionnaire and a plain, explainable match against the published business packs. No model, no profile:
 * every reason shown is a line the person can check against their own answers. Answers are not kept unless the person saves them.
 */
class IdeaFinder
{
    public const SKILLS = [
        'writing' => 'Writing', 'design' => 'Design and making things look good', 'social' => 'Social media', 'teaching' => 'Teaching or explaining',
        'numbers' => 'Working with numbers', 'admin' => 'Admin and keeping things in order', 'languages' => 'Speaking more than one language',
        'selling' => 'Selling and talking to customers', 'organising' => 'Organising people and events',
    ];

    public const ENJOYS = [
        'creative' => 'Creating things', 'people' => 'Meeting and talking to people', 'helping' => 'Helping someone get something done',
        'organising' => 'Planning and organising', 'selling' => 'Selling',
    ];

    public const HOURS = ['3' => 'Up to 3 hours a week', '6' => '4 to 6 hours a week', '10' => '7 hours or more a week'];

    public const BUDGET = ['0' => 'Nothing: R0', '500' => 'Up to R500', '2000' => 'Up to R2 000'];

    public const DEVICE = ['phone' => 'A phone', 'laptop' => 'A phone and a laptop or computer'];

    public const PLACE = ['online' => 'Online only', 'local' => 'In my town', 'both' => 'Either'];

    public const MAX_SAVED = 5;

    /** @return array<string, mixed> the validation rules for the questionnaire */
    public static function rules(): array
    {
        return [
            'skills' => ['required', 'array', 'min:1', 'max:9'], 'skills.*' => ['string', 'in:'.implode(',', array_keys(self::SKILLS))],
            'enjoys' => ['nullable', 'array', 'max:5'], 'enjoys.*' => ['string', 'in:'.implode(',', array_keys(self::ENJOYS))],
            'hours' => ['required', 'in:'.implode(',', array_keys(self::HOURS))],
            'budget' => ['required', 'in:'.implode(',', array_keys(self::BUDGET))],
            'device' => ['required', 'in:'.implode(',', array_keys(self::DEVICE))],
            'place' => ['required', 'in:'.implode(',', array_keys(self::PLACE))],
        ];
    }

    /**
     * Three to five packs that fit, best first, each with the reasons it fits.
     *
     * @param  array{skills: list<string>, enjoys?: list<string>, hours: string, budget: string, device: string, place: string}  $answers
     * @return Collection<int, array{pack: BusinessPack, score: int, why: array<int, string>}>
     */
    public function match(array $answers): Collection
    {
        $skills = (array) $answers['skills'];
        $enjoys = (array) ($answers['enjoys'] ?? []);
        $hours = (int) $answers['hours'];
        $budget = (int) $answers['budget'] * 100;

        /** @var Collection<int, array{pack: BusinessPack, score: int, why: array<int, string>}> $matches */
        $matches = BusinessPack::query()->published()->get()
            ->map(function (BusinessPack $pack) use ($skills, $enjoys, $hours, $budget, $answers) {
                if ($pack->starts_with === 'laptop' && $answers['device'] === 'phone') {
                    return null;   // honest: it needs a laptop the person does not have
                }

                if ($pack->budget_cents > $budget) {
                    return null;
                }

                if ($answers['place'] !== 'both' && $pack->place !== 'both' && $pack->place !== $answers['place']) {
                    return null;
                }

                $why = [];
                $skillHits = array_values(array_intersect($skills, (array) $pack->skills));
                $enjoyHits = array_values(array_intersect($enjoys, (array) $pack->enjoys));
                $score = count($skillHits) * 3 + count($enjoyHits) * 2;

                if ($skillHits !== []) {
                    $why[] = 'It uses what you are good at: '.strtolower(implode(', ', array_map(fn ($s) => self::SKILLS[$s], $skillHits))).'.';
                }

                if ($enjoyHits !== []) {
                    $why[] = 'You said you enjoy '.strtolower(implode(' and ', array_map(fn ($e) => self::ENJOYS[$e], $enjoyHits))).'.';
                }

                if ($pack->hours_per_week <= $hours) {
                    $score += 1;
                    $why[] = 'It can start with about '.$pack->hours_per_week.' hours a week.';
                }

                if ($pack->budget_cents === 0) {
                    $why[] = 'You can start without spending money.';
                }

                return $skillHits === [] && $enjoyHits === [] ? null : ['pack' => $pack, 'score' => $score, 'why' => $why];
            })
            ->filter()
            ->sortByDesc(fn (array $m) => $m['score'] * 1000 - $m['pack']->id)
            ->take(5)
            ->values();

        return $matches;
    }

    /**
     * What the questionnaire page needs to count, as the person answers, how many published packs still fit. It carries only the public
     * facts match() filters on, and the page applies the same rules, so the count never promises more than the results show.
     *
     * @return list<array{w: string, b: int, p: string, s: list<string>, e: list<string>}>
     */
    public function facts(): array
    {
        return BusinessPack::query()->published()->get(['starts_with', 'budget_cents', 'place', 'skills', 'enjoys'])
            ->map(fn (BusinessPack $pack) => ['w' => (string) $pack->starts_with, 'b' => (int) $pack->budget_cents, 'p' => (string) $pack->place, 's' => array_values((array) $pack->skills), 'e' => array_values((array) $pack->enjoys)])
            ->values()->all();
    }

    /** Keeps a person's answers and matches because they asked to; only the newest few are kept. */
    public function save(User $user, array $answers, array $slugs): IdeaFinderResult
    {
        $result = IdeaFinderResult::create(['user_id' => $user->getKey(), 'answers' => $answers, 'pack_slugs' => array_values($slugs), 'created_at' => now()]);
        $keep = IdeaFinderResult::where('user_id', $user->getKey())->orderByDesc('id')->limit(self::MAX_SAVED)->pluck('id');
        IdeaFinderResult::where('user_id', $user->getKey())->whereNotIn('id', $keep)->delete();

        return $result;
    }
}
