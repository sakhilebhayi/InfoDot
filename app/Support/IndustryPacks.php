<?php

namespace App\Support;

/** What a kind of business adds to the general departments (config/industry_packs.php): usual names, and processes of its own. */
final class IndustryPacks
{
    /** @return array<string, array{names: array<string, string>, processes: array<string, string>}> */
    public static function all(): array
    {
        return (array) config('industry_packs', []);
    }

    /** What businesses of this kind usually call the department, or null when they have no other word for it. */
    public static function nameFor(?string $industry, string $department): ?string
    {
        return self::all()[(string) $industry]['names'][$department] ?? null;
    }

    /**
     * The library processes this kind of business adds to a department, in the order of the pack.
     *
     * @return list<string>
     */
    public static function processesFor(?string $industry, string $department): array
    {
        return array_keys(self::all()[(string) $industry]['processes'] ?? [], $department, true);
    }

    /** The department a pack's process belongs to, whatever kind of business copies it, or null when no pack has it. */
    public static function departmentOf(string $slug): ?string
    {
        return collect(self::all())->map(fn (array $pack) => $pack['processes'][$slug] ?? null)->filter()->first();
    }

    /** The kind of business a process was written for (a key of config/industries.php), or null when it is for every business. */
    public static function industryOf(string $slug): ?string
    {
        foreach (self::all() as $industry => $pack) {
            if (isset($pack['processes'][$slug])) {
                return (string) $industry;
            }
        }

        return null;
    }
}
