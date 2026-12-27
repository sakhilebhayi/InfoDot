<?php

namespace App\Support;

use App\Models\ProcessTemplate;
use Illuminate\Support\Facades\Cache;

/**
 * What the next step page's hero shows (owner brief 2026-12-27): for each theme in config/homepage.php, one published process and its first
 * step. Read from the library, so the hero can only show what a visitor will really find; a theme whose process is not published is left out.
 */
final class NextSteps
{
    /**
     * @return list<array{key: string, says: string, headline: string, description: string, stage: ?string, title: string, slug: string, total: int, first: string}>
     */
    public static function get(): array
    {
        $stamp = ProcessTemplate::published()->selectRaw('count(*) as n, max(updated_at) as at')->first();

        return Cache::remember('home.next-steps.'.md5((string) json_encode([$stamp?->only(['n', 'at']), config('homepage.next_steps')])), 600, fn (): array => self::read());
    }

    /** The stage a situation carries into sign-up, or null when the value is not one the company form offers. */
    public static function stage(mixed $value): ?string
    {
        return is_string($value) && array_key_exists($value, (array) config('onboarding.stages')) ? $value : null;
    }

    /** @return list<array<string, mixed>> */
    private static function read(): array
    {
        $situations = (array) config('homepage.next_steps');
        $templates = ProcessTemplate::published()->whereIn('slug', array_column($situations, 'process'))->get()->keyBy('slug');

        $out = [];
        foreach ($situations as $key => $situation) {
            $template = $templates->get($situation['process']);
            if (! $template instanceof ProcessTemplate || empty($template->steps)) {
                continue;
            }
            $out[] = [
                'key' => (string) $key,
                'says' => (string) $situation['says'],
                'headline' => (string) $situation['headline'],
                'description' => (string) $situation['description'],
                'stage' => self::stage($situation['stage']),
                'title' => $template->title,
                'slug' => $template->slug,
                'total' => count($template->steps),
                'first' => (string) $template->steps[0]['title'],
            ];
        }

        return $out;
    }
}
