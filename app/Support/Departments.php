<?php

namespace App\Support;

use App\Support\Processes\CustomerMethods;
use App\Support\Processes\IndustryLibrary;

/** The list of departments a business can have (config/departments.php). */
final class Departments
{
    /** @return array<string, array{name: string, plain_name: string, about: string, platforms: list<string>, processes: list<string>}> */
    public static function all(): array
    {
        return (array) config('departments', []);
    }

    public static function has(?string $key): bool
    {
        return $key !== null && isset(self::all()[$key]);
    }

    /** The department a library process belongs to, or null when the list gives it none. */
    public static function ofTemplate(string $slug): ?string
    {
        foreach (self::all() as $key => $department) {
            if (in_array($slug, $department['processes'], true)) {
                return $key;
            }
        }

        return IndustryPacks::departmentOf($slug) ?? IndustryLibrary::departmentOf($slug) ?? CustomerMethods::departmentOf($slug);
    }
}
