<?php

namespace App\Services\Journey;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff changes to the journey emails (R-78 phase 5): switch a sequence or one email off, change how long after its trigger it is due, and change
 * its subject, heading and text. The built-in wording in config/journey_mail.php stays the default; a saved row overrides it. A missing table or row
 * means "as built".
 */
final class JourneyMailSettings
{
    private const KEY = 'journey.mail.settings';

    /** Forget what was read, so the next call reads the table again. */
    public static function flush(): void
    {
        app()->forgetInstance(self::KEY);
    }

    /** @return Collection<string, object> keyed "sequence|step" */
    private static function rows(): Collection
    {
        // Kept in the application container: one read per request (or per queued job), and a fresh read in every test.
        if (! app()->bound(self::KEY)) {
            app()->instance(self::KEY, Schema::hasTable('journey_mail_settings')
                ? DB::table('journey_mail_settings')->get()->keyBy(fn ($r) => $r->sequence.'|'.$r->step)
                : collect());
        }

        return app(self::KEY);
    }

    public static function sequenceEnabled(string $sequence): bool
    {
        $row = self::rows()->get($sequence.'|*');

        return (bool) ($row->enabled ?? config("journey_mail.sequences.$sequence.enabled", true));
    }

    /**
     * The copy and timing to use for one fixed-step email, or null when staff switched it off.
     *
     * @param  array<string, mixed>  $copy  the built-in definition
     * @return array<string, mixed>|null
     */
    public static function step(string $sequence, string $step, array $copy): ?array
    {
        $row = self::rows()->get($sequence.'|'.$step);

        if ($row === null) {
            return $copy;
        }
        if (! $row->enabled) {
            return null;
        }

        if ($row->after_hours !== null && isset($copy['after_hours'])) {
            $copy['after_hours'] = (int) $row->after_hours;
        }
        foreach (['subject', 'heading'] as $field) {
            if (filled($row->{$field})) {
                $copy[$field] = (string) $row->{$field};
            }
        }
        if (filled($row->body)) {
            $copy['lines'] = array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', (string) $row->body) ?: [])));
        }

        return $copy;
    }

    /** What the admin form shows for one step: the built-in values with any override on top. @return array{enabled: bool, after_hours: ?int, subject: string, heading: string, body: string} */
    public static function form(string $sequence, string $step, array $copy): array
    {
        $row = self::rows()->get($sequence.'|'.$step);

        return [
            'enabled' => $row === null || (bool) $row->enabled,
            'after_hours' => $row?->after_hours !== null ? (int) $row->after_hours : ($copy['after_hours'] ?? null),
            'subject' => filled($row?->subject) ? (string) $row->subject : (string) ($copy['subject'] ?? ''),
            'heading' => filled($row?->heading) ? (string) $row->heading : (string) ($copy['heading'] ?? ''),
            'body' => filled($row?->body) ? (string) $row->body : implode("\n\n", (array) ($copy['lines'] ?? [])),
        ];
    }
}
