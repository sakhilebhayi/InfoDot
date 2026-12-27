<?php

namespace App\Support;

use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Support\Processes\PlatformActions;
use Illuminate\Support\Facades\Cache;

/**
 * What the next step page's hero shows (owner brief 2026-12-27): for each situation in config/homepage.php, the first steps of one published
 * process, the step that opens a Dot platform, the platforms the process names and one public question about it. Everything is read from the
 * library, so the hero can only show what a visitor will really find; a situation whose process is not published is left out.
 */
final class NextSteps
{
    /** How many of the first steps the sheet lists before the one that opens a platform. */
    private const FIRST = 4;

    /**
     * @return list<array{key: string, says: string, headline: string, description: string, stage: ?string, title: string, slug: string, total: int, steps: list<array{number: int, title: string, opens: ?string}>, tools: list<string>, question: ?array{id: int, title: string}}>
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
        $questions = Questions::withoutGlobalScopes()->whereIn('seed_key', array_column($situations, 'question'))
            ->where('visibility', Questions::VISIBILITY_PUBLIC)->whereNull('hidden_at')->whereNull('withdrawn_at')
            ->get(['id', 'question', 'seed_key'])->keyBy('seed_key');

        $out = [];
        foreach ($situations as $key => $situation) {
            $template = $templates->get($situation['process']);
            if (! $template instanceof ProcessTemplate || empty($template->steps)) {
                continue;
            }
            $question = $questions->get($situation['question']);
            $out[] = [
                'key' => (string) $key,
                'says' => (string) $situation['says'],
                'headline' => (string) $situation['headline'],
                'description' => (string) $situation['description'],
                'stage' => self::stage($situation['stage']),
                'title' => $template->title,
                'slug' => $template->slug,
                'total' => count($template->steps),
                'steps' => self::steps($template->steps),
                'tools' => self::tools((string) $template->getAttribute('dot_tools')),
                'question' => $question === null ? null : ['id' => (int) $question->getKey(), 'title' => (string) $question->getAttribute('question')],
            ];
        }

        return $out;
    }

    /**
     * The first steps, then the first later step that opens a platform; without one, the step that follows.
     *
     * @param  list<array<string, mixed>>  $templateSteps
     * @return list<array{number: int, title: string, opens: ?string}>
     */
    private static function steps(array $templateSteps): array
    {
        $steps = collect($templateSteps);
        $opens = fn (array $step): ?string => self::platformOf($step['action'] ?? null);
        $later = $steps->slice(self::FIRST);
        $last = $later->keys()->first(fn (int $i): bool => $opens($steps[$i]) !== null) ?? $later->keys()->first();

        return $steps->filter(fn (array $step, int $i): bool => $i < self::FIRST || $i === $last)
            ->map(fn (array $step, int $i): array => [
                'number' => $i + 1,
                'title' => (string) $step['title'],
                'opens' => $opens($step),
            ])->values()->all();
    }

    private static function platformOf(mixed $action): ?string
    {
        $platform = is_string($action) ? (PlatformActions::ACTIONS[$action]['platform'] ?? null) : null;

        return $platform !== null && BusinessTools::shown($platform) ? $platform : null;
    }

    /** @return list<string> the live platforms the process names, in the order it names them, three at most */
    private static function tools(string $words): array
    {
        preg_match_all('/\bDot\.(Tasks|Files|Sheet|Finance|Forms|HR|docs)\b/i', $words, $named);

        return array_slice(array_values(array_filter(array_unique(array_map('strtolower', $named[1])), BusinessTools::shown(...))), 0, 3);
    }
}
