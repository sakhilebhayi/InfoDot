<?php

namespace App\Services\Journey;

use App\Models\CustomerTry;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use App\Support\Processes\CustomerMethods;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Customer acquisition C7 (owner brief 2026-12-27), behind the customer_results switch: what each way of finding customers brought a business,
 * one question at a time. Only the business's own figures, from the runs this person may see, added up for each way. A figure nobody wrote
 * down is never taken as none, and no way is called the best.
 *
 * @phpstan-type Way array{name: string, run: ProcessRun, when: string, tries: int, few: bool, sums: array<string, int|float|null>, counted: array<string, int>, whole: array<string, int|float|null>, each: float|null, stop: string|null}
 * @phpstan-type Row array{name: string, run: ProcessRun, when: string, few: bool, value: float|null, share: float, text: string, note: string|null}
 */
class CustomerResults
{
    /** The questions, in the order they are offered. */
    public const QUESTIONS = [
        'customers' => 'What brought customers?',
        'time' => 'What took the most time?',
        'each' => 'How many hours for each customer?',
        'stopped' => 'Where did people stop?',
    ];

    /** From reaching somebody to a customer, and what each step is called on the page. */
    public const PATH = ['reached' => 'Reached', 'answered' => 'Answered', 'interested' => 'Interested', 'customers' => 'Customers'];

    /** The step a way without customers stopped at, for each place CustomerStops can name. */
    private const STOPS = ['no_answer' => 'answered', 'no_interest' => 'interested', 'no_sale' => 'customers'];

    public function __construct(private ProcessAccess $access) {}

    /**
     * Every way with a figure written down, the last one tried first.
     *
     * @return Collection<int, Way>
     */
    public function ways(Team $team, User $user): Collection
    {
        return CustomerTry::query()->where('team_id', $team->id)->whereIn('slug', CustomerMethods::slugs())->whereNotNull('counted_at')
            ->whereHas('run', fn ($q) => $q->where('status', '!=', ProcessRun::CANCELLED))
            ->with(['run.process.team', 'run.process.sourceTemplate:id,slug'])->latest('run_id')->get()
            ->filter(fn (CustomerTry $try): bool => $this->written($try) && $this->access->canViewRun($user, $try->run))
            ->groupBy('slug')->map(fn (Collection $tries): array => $this->way($tries))->values()->toBase();
    }

    /**
     * The totals over every way. What those customers paid is left out for whoever may not see it.
     *
     * @param  Collection<int, Way>  $ways
     * @return array{customers: int|null, hours: float|null, spent: int|null, revenue: int|null}
     */
    public function totals(Collection $ways, bool $owner): array
    {
        $sum = fn (string $key): int|float|null => $ways->every(fn (array $way): bool => $way['sums'][$key] === null) ? null : $ways->sum(fn (array $way): int|float => $way['sums'][$key] ?? 0);

        return ['customers' => $sum('customers'), 'hours' => $sum('hours'), 'spent' => $sum('spent'), 'revenue' => $owner ? $sum('revenue') : null];
    }

    /**
     * The ways as bars, for every question but the last.
     *
     * @param  Collection<int, Way>  $ways
     * @return Collection<int, Row>
     */
    public function rows(Collection $ways, string $question): Collection
    {
        $value = fn (array $way): ?float => match ($question) {
            'customers' => $way['sums']['customers'] === null ? null : (float) $way['sums']['customers'],
            'time' => $way['sums']['hours'] === null ? null : (float) $way['sums']['hours'],
            default => $way['each'],
        };
        $most = max(1.0E-9, (float) $ways->max($value));
        // Hours for each customer: the fewest first. The others: the most first. What is not known comes last.
        $sorted = $ways->sortBy(fn (array $way): array => [$value($way) === null ? 1 : 0, ($question === 'each' ? 1 : -1) * (float) $value($way)]);

        return $sorted->map(fn (array $way): array => [
            'name' => $way['name'], 'run' => $way['run'], 'when' => $way['when'], 'few' => $way['few'],
            'value' => $value($way), 'share' => round((float) $value($way) / $most * 100, 1),
            'text' => $this->text($way, $question),
            'note' => $question === 'each' ? null : self::note($way, $question === 'time' ? 'hours' : 'customers'),
        ])->values();
    }

    /**
     * The question answered in a sentence or two, from the figures alone.
     *
     * @param  Collection<int, Way>  $ways
     */
    public function answer(Collection $ways, string $question): string
    {
        return match ($question) {
            'customers' => $this->mostCustomers($ways),
            'time' => $this->mostTime($ways),
            'each' => $this->hoursForEach($ways),
            default => $ways->contains(fn (array $way): bool => $way['stop'] !== null)
                ? 'The marked step is where a way without customers came to a stop.'
                : 'No way has a clear place where people stopped. Either it brought a customer, or too little is written down to tell.',
        };
    }

    /** "1 h 15 min" or "18 hours". */
    public static function hours(float $hours): string
    {
        $minutes = (int) round($hours * 60);
        [$whole, $rest] = [intdiv($minutes, 60), $minutes % 60];

        return match (true) {
            $rest === 0 => number_format($whole, 0, '.', ' ').' '.Str::plural('hour', $whole),
            $whole === 0 => $rest.' min',
            default => number_format($whole, 0, '.', ' ').' h '.$rest.' min',
        };
    }

    /** Which of a way's tries a figure was counted in, when it was not all of them. */
    public static function note(array $way, string $key): ?string
    {
        return $way['counted'][$key] === 0 || $way['counted'][$key] === $way['tries'] ? null : 'Counted in '.$way['counted'][$key].' of '.$way['tries'].' tries';
    }

    private function written(CustomerTry $try): bool
    {
        return collect(array_keys(CustomerTry::FIGURES))->contains(fn (string $key): bool => $try->{$key} !== null);
    }

    /**
     * @param  Collection<int, CustomerTry>  $tries  of one way, the last first
     * @return Way
     */
    private function way(Collection $tries): array
    {
        $sums = $counted = $whole = [];
        foreach ([...array_keys(CustomerTry::FIGURES), 'revenue'] as $key) {
            $known = $tries->whereNotNull($key);
            $counted[$key] = $known->count();
            $sums[$key] = $known->isEmpty() ? null : $known->sum($key);
            // Only a figure every try has can say where people stopped.
            $whole[$key] = $known->count() === $tries->count() ? $sums[$key] : null;
        }

        // Hours and customers have to come from the same tries.
        $both = $tries->whereNotNull('hours')->whereNotNull('customers');
        $won = (int) $both->sum('customers');
        $few = $whole['reached'] !== null && $whole['reached'] < CustomerStops::ENOUGH;
        $last = $tries->firstOrFail()->run;

        return [
            'name' => $last->process->name, 'run' => $last, 'when' => $this->when($tries), 'tries' => $tries->count(), 'few' => $few,
            'sums' => $sums, 'counted' => $counted, 'whole' => $whole,
            'each' => $won > 0 && $both->sum('hours') > 0 ? $both->sum('hours') / $won : null,
            'stop' => $few ? null : self::STOPS[CustomerStops::fromFigures(new CustomerTry(array_intersect_key($whole, CustomerTry::FIGURES))) ?? ''] ?? null,
        ];
    }

    /** @param  Collection<int, CustomerTry>  $tries */
    private function when(Collection $tries): string
    {
        $times = match ($tries->count()) {
            1 => 'once', 2 => 'twice', default => $tries->count().' times'
        };
        if ($tries->contains(fn (CustomerTry $try): bool => $try->run->isOpen())) {
            return $tries->count() === 1 ? 'Trying it now' : 'Trying it now, tried '.$times.' in all';
        }
        $ended = $tries->max(fn (CustomerTry $try) => $try->run->completed_at);

        return 'Tried '.$times.($ended === null ? '' : ($tries->count() === 1 ? ', in ' : ', last in ').$ended->format('F Y'));
    }

    /** @param  Way  $way */
    private function text(array $way, string $question): string
    {
        $hours = $way['sums']['hours'];
        $customers = $way['sums']['customers'];

        return match (true) {
            $question === 'customers' => match ($customers) {
                null => 'Not counted', 0 => 'None yet', default => number_format((int) $customers, 0, '.', ' ')
            },
            $question === 'time' => $hours === null ? 'Not counted' : self::hours((float) $hours),
            $way['each'] !== null => self::hours($way['each']),
            $customers === 0 => 'No customers yet'.($hours === null ? '' : ', after '.self::hours((float) $hours)),
            default => 'Not counted',
        };
    }

    /** @param  Collection<int, Way>  $ways */
    private function mostCustomers(Collection $ways): string
    {
        $known = $ways->filter(fn (array $way): bool => $way['sums']['customers'] !== null);
        if ($known->isEmpty()) {
            return 'You have not written down new customers for any way yet.';
        }
        $all = (int) $known->sum('sums.customers');
        if ($all === 0) {
            return 'No way has brought a new customer yet.';
        }
        $most = (int) $known->max('sums.customers');
        $first = $known->filter(fn (array $way): bool => $way['sums']['customers'] === $most)->values();
        $new = 'new '.Str::plural('customer', $all);

        return match (true) {
            $known->count() === 1 => $first[0]['name'].' brought '.$all.' '.$new.'.',
            $first->count() === 1 => $first[0]['name'].' brought the most: '.$most.' of your '.$all.' '.$new.'.',
            default => $first->count().' ways brought the most: '.$most.' new '.Str::plural('customer', $most).' each.',
        };
    }

    /** @param  Collection<int, Way>  $ways */
    private function mostTime(Collection $ways): string
    {
        $known = $ways->filter(fn (array $way): bool => $way['sums']['hours'] !== null);
        $all = (float) $known->sum('sums.hours');
        if ($all <= 0) {
            return 'You have not written down any hours yet.';
        }
        $most = (float) $known->max('sums.hours');
        $first = $known->filter(fn (array $way): bool => (float) $way['sums']['hours'] === $most)->values();
        if ($first->count() > 1) {
            return $first->count().' ways took the most time: '.self::hours($most).' each.';
        }
        $brought = $first[0]['sums']['customers'];
        $also = $brought === null ? '' : ' It brought '.($brought === 0 ? 'no customers' : $brought.' '.Str::plural('customer', $brought)).($brought === 0 ? ' yet.' : '.');

        return $first[0]['name'].' took '.($known->count() === 1 ? self::hours($all) : 'the most time: '.self::hours($most).', out of '.self::hours($all).' in all').'.'.$also;
    }

    /** @param  Collection<int, Way>  $ways */
    private function hoursForEach(Collection $ways): string
    {
        $known = $ways->filter(fn (array $way): bool => $way['each'] !== null)->sortBy('each')->values();
        if ($known->isEmpty()) {
            return 'This needs hours and at least one new customer for the same way.';
        }
        [$least, $most] = [$known->first(), $known->last()];
        $says = $least['name'].' took '.self::hours($least['each']).' for each new customer.';

        return $known->count() === 1 ? $says : $says.' '.$most['name'].' took '.self::hours($most['each']).'.';
    }
}
