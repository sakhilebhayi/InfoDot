<?php

namespace App\Support\Processes;

use App\Support\Platforms;
use Illuminate\Validation\Rule;

/**
 * Business journey, Phase A: the full shape of a process, shared by a business's process versions and by the library's templates.
 *
 * A process is one set of steps in three layers. Each step names the lowest level it belongs to; a process records the level its business
 * chose and shows and runs the steps up to that level. A step or a version with no level is Essential, so everything written before the
 * levels existed reads and runs as it did.
 */
final class ProcessShape
{
    public const ESSENTIAL = 'essential';

    /** @var array<string, array{name: string, about: string}> in order, lowest first */
    public const LEVELS = [
        'essential' => ['name' => 'Essential', 'about' => 'The few steps every business needs to get it done.'],
        'structured' => ['name' => 'Structured', 'about' => 'Adds the checks and records a growing business needs.'],
        'advanced' => ['name' => 'Advanced', 'about' => 'Adds the controls and reviews of an established business.'],
    ];

    /** @var array<string, array{name: string, about: string}> where a business is in its life */
    public const STAGES = [
        'start' => ['name' => 'Start', 'about' => 'From an idea to a business that trades.'],
        'manage' => ['name' => 'Manage', 'about' => 'Running the business well every day.'],
        'grow' => ['name' => 'Grow', 'about' => 'Growing, protecting and handing on the business.'],
    ];

    /**
     * The six journey levels a business works through on its desk (Phase C, owner decision 9 December 2026). They sit inside the three
     * stages; each library template belongs to one level. Number => name, what it is for, and the stage it sits in.
     *
     * @var array<int, array{name: string, about: string, stage: string}>
     */
    public const JOURNEY_LEVELS = [
        1 => ['name' => 'Business foundations', 'about' => 'From an idea to a defined, registered business with a plan.', 'stage' => 'start'],
        2 => ['name' => 'Setting up the business', 'about' => 'The systems you need to start trading and serve customers.', 'stage' => 'start'],
        3 => ['name' => 'Running the business', 'about' => 'The everyday work, done the same way every time.', 'stage' => 'manage'],
        4 => ['name' => 'Taking on and managing staff', 'about' => 'From doing everything yourself to an organised staff.', 'stage' => 'manage'],
        5 => ['name' => 'Improving performance', 'about' => 'Measuring how well the business runs and making it better.', 'stage' => 'manage'],
        6 => ['name' => 'Expansion and long-term growth', 'about' => 'New markets, funding, structure and the future of the business.', 'stage' => 'grow'],
    ];

    /** A known journey level, or null. */
    public static function journeyLevel(mixed $level): ?int
    {
        $level = is_numeric($level) ? (int) $level : null;

        return $level !== null && isset(self::JOURNEY_LEVELS[$level]) ? $level : null;
    }

    /**
     * The journey level of every library template, by slug, from database/processes/journey_levels.php.
     *
     * @return array<string, int>
     */
    public static function journeyLevelsBySlug(): array
    {
        $file = database_path('processes/journey_levels.php');

        return is_file($file) ? (array) require $file : [];
    }

    /** The library's maturity values, kept for older links and reports, and the stage each became. */
    public const STAGE_OF_MATURITY = ['getting_started' => 'start', 'growing' => 'manage', 'established' => 'grow'];

    /**
     * The written sections of a process, with the label a reader sees, in reading order. Name, steps, level, platforms and success
     * indicators are kept apart because they are not plain text.
     *
     * @var array<string, array{label: string, max: int, hint: string}>
     */
    public const SECTIONS = [
        'purpose' => ['label' => 'What it is for', 'max' => 1000, 'hint' => ''],
        'trigger' => ['label' => 'When it starts', 'max' => 255, 'hint' => 'A client signs the quote'],
        'prerequisites' => ['label' => 'Before you start', 'max' => 1000, 'hint' => 'What must already be in place'],
        'required_information' => ['label' => 'Information you need', 'max' => 1000, 'hint' => 'The facts and details to gather first'],
        'resources' => ['label' => 'What you need', 'max' => 1000, 'hint' => 'Tools, accounts, money, equipment'],
        'involved' => ['label' => 'Who is involved', 'max' => 1000, 'hint' => 'Who does what'],
        'approvers' => ['label' => 'Who signs it off', 'max' => 500, 'hint' => 'The role that approves the result'],
        'duration' => ['label' => 'How long it takes', 'max' => 255, 'hint' => 'About a week from start to finish'],
        'documents' => ['label' => 'Documents to keep', 'max' => 1000, 'hint' => 'Forms, templates and records'],
        'expected_outcome' => ['label' => 'What done looks like', 'max' => 1000, 'hint' => ''],
        'completion_criteria' => ['label' => 'When it is complete', 'max' => 1000, 'hint' => 'How anyone can tell it is finished'],
        'measures' => ['label' => 'How you check it went well', 'max' => 1000, 'hint' => ''],
        'common_mistakes' => ['label' => 'Common mistakes', 'max' => 1000, 'hint' => 'What usually goes wrong, and how to avoid it'],
        'examples' => ['label' => 'Examples', 'max' => 2000, 'hint' => 'How different businesses do it'],
        'scripts' => ['label' => 'Words you can use', 'max' => 2000, 'hint' => 'What to say or write'],
        'troubleshooting' => ['label' => 'If it is not working', 'max' => 2000, 'hint' => 'What you see, and what to change'],
        'improvement' => ['label' => 'How to do it better', 'max' => 2000, 'hint' => 'What to try once it works'],
    ];

    /**
     * The sections a way of finding customers has on top of the others (customer acquisition C1). Any process may use them; most do not, so
     * the editor offers them only where they are filled in, and a page shows them after the steps.
     *
     * @var list<string>
     */
    public const EXTRA_SECTIONS = ['examples', 'scripts', 'troubleshooting', 'improvement'];

    /** At most this many success indicators on one process. */
    public const MAX_INDICATORS = 8;

    /** @return list<string> */
    public static function levelKeys(): array
    {
        return array_keys(self::LEVELS);
    }

    public static function levelName(?string $level): string
    {
        return self::LEVELS[self::level($level)]['name'];
    }

    /** A known level, or Essential. */
    public static function level(mixed $level): string
    {
        return is_string($level) && isset(self::LEVELS[$level]) ? $level : self::ESSENTIAL;
    }

    /**
     * The steps a process at `$level` shows and runs, in order, renumbered from nothing: a step belongs when its own level is at or below.
     *
     * @param  list<array<string, mixed>>|null  $steps
     * @return list<array<string, mixed>>
     */
    public static function stepsFor(?array $steps, ?string $level): array
    {
        $ceiling = array_search(self::level($level), self::levelKeys(), true);

        return array_values(array_filter((array) $steps, fn (array $s) => array_search(self::level($s['level'] ?? null), self::levelKeys(), true) <= $ceiling));
    }

    /**
     * The Dot platforms a process can recommend: every platform a person can see, except InfoDot itself. Key => name.
     *
     * @return array<string, string>
     */
    public static function platformChoices(): array
    {
        return collect(Platforms::visible())->except('infodot')->map(fn (array $p, string $key) => (string) ($p['name'] ?? $key))->all();
    }

    /**
     * Recommended platforms reduced to known registry keys, in the registry's order, without repeats.
     *
     * @return list<string>
     */
    public static function platforms(mixed $keys): array
    {
        $wanted = array_map('strval', array_filter((array) $keys, 'is_scalar'));

        return array_values(array_filter(array_keys(self::platformChoices()), fn (string $key) => in_array($key, $wanted, true)));
    }

    /**
     * Success indicators reduced to the rows that have a name, each with a name, a unit and how it is measured.
     *
     * @return list<array{name: string, unit: ?string, how: ?string}>
     */
    public static function indicators(mixed $rows): array
    {
        $text = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;

        return array_slice(array_values(array_filter(array_map(fn ($r) => is_array($r) ? [
            'name' => (string) $text($r['name'] ?? null, 120),
            'unit' => $text($r['unit'] ?? null, 40),
            'how' => $text($r['how'] ?? null, 300),
        ] : null, (array) $rows), fn ($r) => $r !== null && $r['name'] !== '')), 0, self::MAX_INDICATORS);
    }

    /**
     * Validation rules for the shape's fields, shared by the process editor and the template review editor.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::SECTIONS as $field => $section) {
            $rules[$field] = ['nullable', 'string', 'max:'.$section['max']];
        }

        return $rules + [
            'platforms' => ['nullable', 'array', 'max:12'],
            'platforms.*' => ['string', Rule::in(array_keys(self::platformChoices()))],
            'indicators' => ['nullable', 'array', 'max:'.self::MAX_INDICATORS],
            'indicators.*.name' => ['nullable', 'string', 'max:120'],
            'indicators.*.unit' => ['nullable', 'string', 'max:40'],
            'indicators.*.how' => ['nullable', 'string', 'max:300'],
            'steps.*.level' => ['nullable', Rule::in(self::levelKeys())],
        ];
    }
}
