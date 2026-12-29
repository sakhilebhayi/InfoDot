<?php

namespace App\Support\Processes;

use Illuminate\Support\Facades\DB;

/**
 * Brings a correction in the library's files to templates that are already loaded. Loading never touches an existing template
 * (TemplateDrafts), so a published one would keep its old wording. A corrections file lists, for each template, a fingerprint of every
 * text the library has since corrected. A text that still has that fingerprint is replaced by the one in the library's file. A text
 * a reviewer has changed no longer has it and is left exactly as it is. Running it again changes nothing.
 */
final class LibraryCorrections
{
    /** Returns how many templates were corrected. */
    public static function apply(string $correctionsFile, string $batchPattern): int
    {
        /** @var array<string, array{fields?: array<string, string>, steps?: array<int, string>, needs?: array<int, string>}> $corrections */
        $corrections = require $correctionsFile;
        $library = [];
        foreach (glob($batchPattern) ?: [] as $file) {
            $library += (array) require $file;
        }

        $corrected = 0;
        foreach (DB::table('process_templates')->whereIn('slug', array_keys($corrections))->get() as $row) {
            $changes = self::changes((array) $row, $corrections[$row->slug], $library[$row->slug] ?? []);
            if ($changes !== []) {
                $corrected += DB::table('process_templates')->where('id', $row->id)
                    ->update([...$changes, 'version' => (int) $row->version + 1, 'updated_at' => now()]);
            }
        }

        return $corrected;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{fields?: array<string, string>, steps?: array<int, string>, needs?: array<int, string>}  $wanted
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    private static function changes(array $row, array $wanted, array $source): array
    {
        $changes = [];
        foreach ($wanted['fields'] ?? [] as $field => $old) {
            $current = $field === 'indicators' ? json_decode((string) $row[$field], true) : $row[$field];
            if (isset($source[$field]) && self::fingerprint($current) === $old) {
                $changes[$field] = is_array($source[$field]) ? json_encode($source[$field]) : $source[$field];
            }
        }

        $steps = (array) json_decode((string) $row['steps'], true);
        $before = $steps;
        foreach ($wanted['steps'] ?? [] as $i => $old) {
            if (isset($steps[$i], $source['steps'][$i]) && self::step($steps[$i]) === $old) {
                $steps[$i] = [...$steps[$i], 'title' => $source['steps'][$i]['title'], 'instructions' => $source['steps'][$i]['instructions']];
            }
        }

        foreach ($wanted['needs'] ?? [] as $i => $old) {
            if (isset($steps[$i]['needs'], $source['steps'][$i]['needs']) && self::fingerprint($steps[$i]['needs']) === $old) {
                $steps[$i]['needs'] = $source['steps'][$i]['needs'];
            }
        }

        return $steps === $before ? $changes : [...$changes, 'steps' => json_encode($steps)];
    }

    /** @param  array<string, mixed>  $step */
    public static function step(array $step): string
    {
        return self::fingerprint(($step['title'] ?? '')."\n".($step['instructions'] ?? ''));
    }

    public static function fingerprint(mixed $value): string
    {
        // MySQL keeps the keys of a JSON object in its own order, so an indicator is compared by its sorted keys.
        if (is_array($value)) {
            $value = json_encode(array_map(function (mixed $item): mixed {
                if (is_array($item)) {
                    ksort($item);
                }

                return $item;
            }, $value));
        }

        return substr(hash('sha256', trim((string) $value)), 0, 16);
    }
}
