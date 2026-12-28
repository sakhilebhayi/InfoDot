<?php

namespace App\Support\Processes;

use App\Models\ProcessTemplate;
use Illuminate\Support\Collection;

/**
 * Customer acquisition C1 (owner brief 2026-12-27): the ways of finding customers, from database/processes/customer_methods.php. A way is an
 * ordinary process of the library. This only says which processes are ways of finding customers, how they are grouped and where to begin.
 *
 * @phpstan-type Method array{template: ProcessTemplate, line: string, cost: string, first: ?string}
 */
final class CustomerMethods
{
    /** What a way mostly takes, in the words of the page. */
    public const COSTS = ['time' => 'Mostly your time', 'money' => 'Needs a budget', 'both' => 'Time and some money'];

    /** The files the ways written for this page are in. They are kept apart from the general batches: nobody is given one, a business chooses it. */
    public const FILES = 'processes/method_*.php';

    /**
     * @return array{
     *     starts: array<string, array{name: string, about: string, methods: list<string>}>,
     *     groups: array<string, array{name: string, about: string, department: string, methods: array<string, array{line: string, cost: string, first?: string}>}>
     * }
     */
    public static function all(): array
    {
        return require database_path('processes/customer_methods.php');
    }

    /** @return list<string> every way of finding customers, by slug */
    public static function slugs(): array
    {
        return array_merge(...array_values(array_map(fn (array $group): array => array_keys($group['methods']), self::all()['groups'])));
    }

    /**
     * The department a way goes to once a business makes it its own: it is not on the list of what every business is offered
     * (config/departments.php), which places the processes that were there before.
     */
    public static function departmentOf(string $slug): ?string
    {
        foreach (self::all()['groups'] as $group) {
            if (isset($group['methods'][$slug])) {
                return $group['department'];
            }
        }

        return null;
    }

    /**
     * The groups that have a published way, each way with its process.
     *
     * @param  Collection<string, ProcessTemplate>  $published  by slug
     * @return Collection<string, array{name: string, about: string, methods: non-empty-list<Method>}>
     */
    public static function groups(Collection $published): Collection
    {
        return collect(self::all()['groups'])->map(function (array $group) use ($published): array {
            $methods = [];
            foreach ($group['methods'] as $slug => $method) {
                if (($template = $published->get($slug)) !== null) {
                    $methods[] = ['template' => $template, 'line' => $method['line'], 'cost' => self::COSTS[$method['cost']], 'first' => $method['first'] ?? null];
                }
            }

            return ['name' => $group['name'], 'about' => $group['about'], 'methods' => $methods];
        })->filter(fn (array $group): bool => $group['methods'] !== []);
    }

    /**
     * Where a business can begin, each with the published ways that fit.
     *
     * @param  Collection<string, ProcessTemplate>  $published  by slug
     * @return Collection<string, array{name: string, about: string, methods: Collection<int, ProcessTemplate>}>
     */
    public static function starts(Collection $published): Collection
    {
        return collect(self::all()['starts'])->map(fn (array $start): array => [
            'name' => $start['name'],
            'about' => $start['about'],
            'methods' => collect($start['methods'])->map(fn (string $slug): ?ProcessTemplate => $published->get($slug))->filter()->values(),
        ])->filter(fn (array $start): bool => $start['methods']->isNotEmpty());
    }

    /**
     * Every published way, by slug.
     *
     * @return Collection<string, ProcessTemplate>
     */
    public static function published(): Collection
    {
        return ProcessTemplate::published()->whereIn('slug', self::slugs())->get(['id', 'slug', 'title', 'updated_at'])->keyBy('slug')->toBase();
    }
}
