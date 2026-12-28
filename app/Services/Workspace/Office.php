<?php

namespace App\Services\Workspace;

use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Support\EcosystemHandoff;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Digital office, O2: the business workspace laid out as an office. Every Dot platform the company holds and this person can open sits in
 * the department it serves; a platform that reports to InfoDot gets a card with its own figures and the work open for this person, one
 * that does not report yet gets a single line. Everything is read from what the platforms last reported: nothing here calls a platform.
 */
class Office
{
    /** Items shown on one card; the rest are one link away on the platform. */
    public const CARD_ITEMS = 3;

    /** Lines in "Needs your attention" before the rest fold under "Show N more". */
    public const ATTENTION = 8;

    /** @var array<string, array{label: string, about: string, platforms: list<string>}> */
    public const DEPARTMENTS = [
        'work' => ['label' => 'Work and operations', 'about' => 'What needs doing, and where each project stands.', 'platforms' => ['tasks', 'projects']],
        'money' => ['label' => 'Money and records', 'about' => 'Money in and out, and the documents the business runs on.', 'platforms' => ['finance', 'files', 'docs', 'sheet']],
        'people' => ['label' => 'People', 'about' => 'The people who work here: leave, onboarding and certificates.', 'platforms' => ['hr']],
        'customers' => ['label' => 'Customers and communication', 'about' => 'Who is waiting on the business, and what they sent in.', 'platforms' => ['engage', 'pulse', 'forms', 'emall']],
        'tools' => ['label' => 'Performance and tools', 'about' => 'How the business is doing, and the tools that keep it running.', 'platforms' => ['analytics', 'assets', 'agents', 'press', 'design']],
    ];

    /**
     * What each card says the platform runs for the business, and what it says when nothing is waiting.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const VOICE = [
        'tasks' => ['What needs doing, and by whom', 'No task is overdue or due today.'],
        'projects' => ['Your projects, milestones and approvals', 'No project work is overdue or due today.'],
        'hr' => ['Leave, onboarding and certificates', 'No leave, onboarding or certificate needs a decision.'],
        'finance' => ['Money in and out', 'No invoice or bill needs attention.'],
        'files' => ['The company\'s files and who they are shared with', 'Nothing in Dot.Files is waiting for you.'],
        'docs' => ['Documents being written', 'No document is waiting for you.'],
        'sheet' => ['Workbooks and trackers', 'No workbook is waiting for approval.'],
        'engage' => ['Engagements, approvals and signatures', 'No engagement is waiting for you.'],
        'pulse' => ['Conversations with customers', 'No customer is waiting for a reply.'],
        'forms' => ['Forms and what people send in', 'No submission is waiting for review.'],
        'emall' => ['Your shop: orders and returns', 'No order or return is waiting for you.'],
        'analytics' => ['How the business is doing', 'No alert is open.'],
        'assets' => ['Equipment, maintenance and support calls', 'No work order or support call is waiting.'],
        'agents' => ['Work your agents do, and what they need approved', 'No agent is waiting for approval.'],
        'press' => ['Presentations and publications', 'No deck is waiting for review.'],
        'design' => ['Brand and design work', 'No design is waiting for review.'],
    ];

    public function __construct(private PlatformActivityFeed $feed) {}

    /**
     * @param  Collection<string, array<string, mixed>>  $rows  the company's catalogue rows (CompanyCatalogue::rows), keyed by platform
     * @param  list<array{kind: string, title: string, why: string, url: string, urgent: bool}>  $today  InfoDot's own work for today
     * @return array{attention: list<array<string, mixed>>, attention_total: int, sources: list<string>, departments: list<array<string, mixed>>}
     */
    public function for(Team $team, User $user, bool $approver, Collection $rows, array $today): array
    {
        // Every platform the company holds and this person may use; one that cannot be reached right now keeps its desk, marked unavailable.
        $open = $rows->filter(fn (array $row) => $row['held'] === true && ($row['open'] === true || ($row['allowed'] ?? false) === true));
        $reported = collect($this->feed->office($team, $user, $approver))->keyBy('platform')->only($open->keys()->all());

        $attention = collect($today)->where('urgent', true)->map(fn (array $i) => [
            'platform' => 'infodot', 'name' => 'InfoDot', 'logo' => null, 'title' => $i['title'], 'what' => $i['why'], 'url' => $i['url'],
            'priority' => 'high', 'label' => UserNotice::PRIORITIES['high'], 'due' => null, 'overdue' => false,
        ])->values()->concat(
            collect($this->feed->attention($team, $user, $approver, 200))
                ->filter(fn (array $i) => $open->has($i['platform']))
                ->map(fn (array $i) => $this->line($i, $team)),
        );

        $departments = [];
        $placed = [];

        foreach (self::DEPARTMENTS as $key => $department) {
            $cards = [];
            $idle = [];

            foreach ($department['platforms'] as $platform) {
                if (! $open->has($platform)) {
                    continue;
                }

                $placed[] = $platform;

                if ($reported->has($platform)) {
                    $cards[] = $this->card($reported[$platform], $open[$platform], $team);
                } else {
                    $idle[] = $this->idle($platform, $open[$platform], $team);
                }
            }

            // Customers always has InfoDot's own front desk, and People the company's roster for those who manage it.
            if ($cards !== [] || $idle !== [] || $key === 'customers' || ($key === 'people' && $approver)) {
                $departments[] = ['key' => $key, 'label' => $department['label'], 'about' => $department['about'], 'cards' => $cards, 'idle' => $idle];
            }
        }

        // Anything else the company holds (a specialised platform) is listed once, so nothing it holds goes missing from the office.
        $others = $open->keys()->reject(fn ($key) => in_array($key, $placed, true) || $key === 'infodot')
            ->map(fn ($key) => $reported->has($key) ? ['card' => $this->card($reported[$key], $open[$key], $team)] : ['idle' => $this->idle((string) $key, $open[$key], $team)]);

        if ($others->isNotEmpty()) {
            $departments[] = [
                'key' => 'other', 'label' => 'Other tools', 'about' => 'The specialised platforms the business also uses.',
                'cards' => $others->pluck('card')->filter()->values()->all(), 'idle' => $others->pluck('idle')->filter()->values()->all(),
            ];
        }

        return [
            'attention' => $attention->take(50)->values()->all(),
            'attention_total' => $attention->count(),
            'sources' => $attention->pluck('name')->unique()->values()->all(),
            'departments' => $departments,
        ];
    }

    /**
     * The departments as rooms: each counts what waits in it for this person, and says whether any of it is late. People with nothing to show
     * is left out.
     *
     * @param  array{attention: list<array<string, mixed>>, attention_total: int, sources: list<string>, departments: list<array<string, mixed>>}  $office  the answer of for()
     * @param  array{items: list<array<string, mixed>>, total: int}  $customers  Workspace::customers()
     * @param  list<array<string, mixed>>  $today  Workspace::today()
     * @return list<array<string, mixed>>
     */
    public static function rooms(array $office, array $customers, array $today): array
    {
        $attention = collect($office['attention']);
        $rooms = [];

        foreach ($office['departments'] as $d) {
            if ($d['key'] === 'people' && $d['cards'] === [] && $d['idle'] === []) {
                continue;
            }

            $platforms = $d['key'] === 'other'
                ? collect($d['cards'])->pluck('platform')->concat(collect($d['idle'])->pluck('platform'))->all()
                : (self::DEPARTMENTS[$d['key']]['platforms'] ?? []);
            $lines = $attention->whereIn('platform', $platforms);
            $need = $lines->count() + ($d['key'] === 'customers' ? $customers['total'] + collect($today)->where('urgent', true)->count() : 0);
            $over = $lines->where('overdue', true)->count() > 0 || $lines->where('priority', 'critical')->count() > 0;
            $rooms[] = [...$d, 'need' => $need, 'tone' => $over ? 'over' : ($need > 0 ? 'wait' : 'calm')];
        }

        return $rooms;
    }

    /**
     * A link that opens the record on its platform, signed in and in this company. The feed only keeps links on the platform's own https
     * host, so only the path travels; the platform's own permissions decide again when it opens.
     */
    public static function open(string $platform, ?string $url, Team $team): string
    {
        $path = null;

        if (is_string($url)) {
            $parts = parse_url($url);
            $path = is_array($parts) ? ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '') : null;
        }

        $safe = EcosystemHandoff::safeRedirect($path);

        return route('platform.launch', ['platform' => $platform, 'company' => $team->uuid] + ($safe !== null && $safe !== '/' ? ['redirect' => $safe] : []));
    }

    public static function logo(string $platform): ?string
    {
        return file_exists(resource_path('img/apps/'.$platform.'.png')) ? 'resources/img/apps/'.$platform.'.png' : null;
    }

    /**
     * @param  array<string, mixed>  $feed  one platform from PlatformActivityFeed::office()
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function card(array $feed, array $row, Team $team): array
    {
        $platform = (string) $feed['platform'];
        $items = collect($feed['items']);

        return [
            'platform' => $platform,
            'name' => (string) $row['name'],
            'logo' => self::logo($platform),
            'about' => self::VOICE[$platform][0] ?? (string) $row['tagline'],
            'empty' => self::VOICE[$platform][1] ?? 'Nothing here is waiting for you.',
            'figures' => array_map(fn (array $f) => $f + ['open' => $f['url'] !== null ? self::open($platform, $f['url'], $team) : null], array_slice($feed['figures'], 0, 4)),
            'items' => $items->take(self::CARD_ITEMS)->map(fn (array $i) => $this->line($i, $team))->values()->all(),
            'more' => max(0, $items->count() - self::CARD_ITEMS),
            'open' => self::open($platform, null, $team),
            'reported_at' => $feed['reported_at'],
            'quiet' => $feed['quiet'],
            'unavailable' => $row['open'] !== true,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{platform: string, name: string, logo: ?string, about: string, open: string, unavailable: bool}
     */
    private function idle(string $platform, array $row, Team $team): array
    {
        return ['platform' => $platform, 'name' => (string) $row['name'], 'logo' => self::logo($platform), 'about' => self::VOICE[$platform][0] ?? (string) $row['tagline'], 'open' => self::open($platform, null, $team), 'unavailable' => $row['open'] !== true];
    }

    /**
     * @param  array<string, mixed>  $item  one item from PlatformActivityFeed
     * @return array<string, mixed>
     */
    private function line(array $item, Team $team): array
    {
        /** @var Carbon|null $due */
        $due = $item['due'];

        return [
            'platform' => $item['platform'], 'name' => $item['name'], 'logo' => self::logo((string) $item['platform']),
            'title' => $item['title'], 'what' => $item['what'], 'url' => self::open((string) $item['platform'], (string) $item['url'], $team),
            'priority' => $item['priority'], 'label' => UserNotice::PRIORITIES[$item['priority']] ?? '',
            'due' => $due, 'overdue' => $due !== null && $due->lt(Rhythm::today()),
        ];
    }
}
