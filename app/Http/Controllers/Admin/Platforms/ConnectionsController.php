<?php

namespace App\Http\Controllers\Admin\Platforms;

use App\Http\Controllers\Controller;
use App\Models\ConnectCallStat;
use App\Models\PlatformCatalogueEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\Connect\Connections;
use App\Services\Connect\EventOutbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The staff view of how the platforms work together (R-81), for platform administrators (route middleware): which
 * platform may call which and for what, how many tokens InfoDot issued and refused for each pair, and the people and
 * company changes waiting to be told to the platforms. Every figure is a row InfoDot wrote. Nothing here names a
 * person's content, and no token or secret is ever read into the page.
 */
class ConnectionsController extends Controller
{
    private const PER_PAGE = 30;

    private const DAYS = 7;

    public function index(Request $request, Connections $connections, EventOutbox $outbox): View
    {
        $data = $request->validate(['state' => ['nullable', Rule::in(['waiting', 'parked', 'delivered'])]]);
        $state = $data['state'] ?? 'waiting';

        $stats = ConnectCallStat::query()->where('day', '>=', now()->subDays(self::DAYS - 1)->toDateString())->get()->groupBy(fn (ConnectCallStat $s) => $s->caller.'>'.$s->receiver);

        // Every pair that is allowed, and every pair that asked in the period even if it is not (a refusal is worth seeing).
        $pairs = collect((array) config('connect.connections', []))
            ->flatMap(fn ($receivers, $caller) => collect(array_keys((array) $receivers))->map(fn ($receiver) => $caller.'>'.$receiver))
            ->merge($stats->keys())->unique()->sort()->values()
            ->map(function (string $pair) use ($connections, $stats) {
                [$caller, $receiver] = explode('>', $pair, 2);
                $rows = $stats->get($pair, collect());
                $of = fn (string $kind, string $column) => (int) $rows->where('kind', $kind)->sum($column);
                $lastRefused = $rows->whereNotNull('last_refused_at')->sortByDesc('last_refused_at')->first();

                return [
                    'caller' => $caller,
                    'receiver' => $receiver,
                    'scopes' => $connections->scopes($caller, $receiver),
                    'as_itself' => $of(ConnectCallStat::SERVICE, 'issued'),
                    'for_people' => $of(ConnectCallStat::ON_BEHALF, 'issued'),
                    'refused' => (int) $rows->sum('refused'),
                    'last_issued_at' => $rows->max('last_issued_at'),
                    'last_refusal' => $lastRefused?->last_refusal,
                    'last_refused_at' => $lastRefused?->last_refused_at,
                ];
            });

        $events = DB::table('connect_outbox')
            ->when($state === 'waiting', fn ($q) => $q->whereNull('sent_at')->whereNull('failed_at'))
            ->when($state === 'parked', fn ($q) => $q->whereNull('sent_at')->whereNotNull('failed_at'))
            ->when($state === 'delivered', fn ($q) => $q->whereNotNull('sent_at'))
            ->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();

        $keys = collect($events->items())->pluck('order_key')->unique();

        return view('admin.platforms.connections', [
            'enabled' => (bool) config('connect.enabled'),
            'days' => self::DAYS,
            'pairs' => $pairs,
            'names' => collect((array) config('ecosystem.platforms', []))->map(fn ($entry) => (string) ($entry['name'] ?? '')),
            'subscribers' => $outbox->subscribers(),
            'state' => $state,
            'events' => $events,
            'companies' => Team::whereIn('uuid', $keys)->get()->keyBy('uuid'),
            'people' => User::whereIn('uuid', $keys)->get(['uuid', 'name'])->keyBy('uuid'),
            'counts' => [
                'waiting' => DB::table('connect_outbox')->whereNull('sent_at')->whereNull('failed_at')->count(),
                'parked' => DB::table('connect_outbox')->whereNull('sent_at')->whereNotNull('failed_at')->count(),
                'delivered' => DB::table('connect_outbox')->whereNotNull('sent_at')->count(),
            ],
            'when' => fn ($at) => $at === null ? null : Carbon::parse($at)->timezone(config('app.timezone'))->format('j M Y, H:i'),
        ]);
    }

    public function retry(Request $request, EventOutbox $outbox, int $row): RedirectResponse
    {
        $event = DB::table('connect_outbox')->where('id', $row)->first();
        abort_if($event === null, 404);

        $back = redirect()->route('admin.platforms.connections', ['state' => $request->input('state') === 'parked' ? 'parked' : 'waiting']);

        if (! $outbox->retry($row)) {
            return $back->with('status', 'That event has already been delivered. Nothing was changed.');
        }

        PlatformCatalogueEvent::create([
            'actor_id' => $request->user()->id, 'subject_type' => 'connect_outbox', 'subject_key' => (string) $event->event_id, 'type' => 'delivery_retried',
            'before' => ['platform' => (string) $event->platform_key, 'attempts' => (int) $event->attempts, 'parked' => $event->failed_at !== null],
            'after' => ['attempts' => 0, 'parked' => false],
            'reason' => 'Retried from the admin centre.', 'created_at' => now(),
        ]);

        return $back->with('status', 'The event is queued again and will be sent within a minute.');
    }
}
