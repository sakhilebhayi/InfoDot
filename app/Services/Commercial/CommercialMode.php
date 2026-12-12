<?php

namespace App\Services\Commercial;

use App\Models\PlatformCatalogueEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Whether InfoDot takes money (commercial readiness brief, section 7). Three modes:
 *
 * - preparation: people use what is free, no payment starts anywhere. The default, and what an empty database means.
 * - ready: plans, prices and keys may be set and checked, and still no payment starts.
 * - live: new payments may start.
 *
 * The mode is the latest `commercial` entry in the append-only admin audit trail, so every change carries who made it, when
 * and why, and nothing but an administrator's change writes one: a deploy or a migration never does. COMMERCIAL_FORCE_OFF holds
 * the effective mode at preparation (the emergency stop). Leaving live stops NEW payments only: licences, entitlements and
 * tickets already paid for are kept, renewals and refunds already in Dot.Finance's hands carry on, and nobody is locked out.
 */
class CommercialMode
{
    public const PREPARATION = 'preparation';

    public const READY = 'ready';

    public const LIVE = 'live';

    public const MODES = [self::PREPARATION, self::READY, self::LIVE];

    public const SUBJECT = 'commercial';

    /** Which mode may follow which. Live is reached only from ready; any mode may step back. */
    private const NEXT = [
        self::PREPARATION => [self::READY],
        self::READY => [self::PREPARATION, self::LIVE],
        self::LIVE => [self::READY, self::PREPARATION],
    ];

    /** The mode an administrator chose last, ignoring the emergency stop. */
    public function chosen(): string
    {
        $after = $this->latest()?->getAttribute('after');
        $mode = is_array($after) ? ($after['mode'] ?? null) : null;

        return is_string($mode) && in_array($mode, self::MODES, true) ? $mode : self::PREPARATION;
    }

    /** The mode in force: the chosen one, unless the emergency stop holds it at preparation. */
    public function current(): string
    {
        return $this->forcedOff() ? self::PREPARATION : $this->chosen();
    }

    public function forcedOff(): bool
    {
        return (bool) config('commercial.force_off', false);
    }

    public function isLive(): bool
    {
        return $this->current() === self::LIVE;
    }

    /** @return list<string> the modes an administrator may move to from the chosen one */
    public function allowedNext(): array
    {
        return self::NEXT[$this->chosen()];
    }

    /** The latest change, for the page: who, when, why. */
    public function latest(): ?PlatformCatalogueEvent
    {
        return PlatformCatalogueEvent::where('subject_type', self::SUBJECT)->where('subject_key', 'mode')->orderByDesc('id')->first();
    }

    /**
     * An administrator moves InfoDot to another mode. The typed confirmation must be the target mode's name, and the reason is kept.
     *
     * @throws CommercialRefused
     */
    public function change(User $actor, string $to, string $confirmation, string $reason): string
    {
        Gate::forUser($actor)->authorize('administer-platforms');

        // One change at a time: a second administrator pressing at the same moment waits, then sees the new mode.
        return Cache::lock('commercial-mode-change', 10)->block(5, fn () => DB::transaction(function () use ($actor, $to, $confirmation, $reason) {
            $from = $this->chosen();

            if (! in_array($to, self::NEXT[$from], true)) {
                throw new CommercialRefused($to === $from
                    ? 'InfoDot is already in '.self::label($to).'. Nothing was changed.'
                    : 'InfoDot cannot move from '.self::label($from).' straight to '.self::label($to).'. Nothing was changed.');
            }

            if (Str::lower(trim($confirmation)) !== $to) {
                throw new CommercialRefused('Type "'.$to.'" to confirm. Nothing was changed.');
            }

            PlatformCatalogueEvent::create([
                'actor_id' => $actor->id, 'subject_type' => self::SUBJECT, 'subject_key' => 'mode', 'type' => 'mode_changed',
                'before' => ['mode' => $from], 'after' => ['mode' => $to], 'reason' => Str::limit($reason, 250, ''), 'created_at' => now(),
            ]);

            return $to;
        }));
    }

    public static function label(string $mode): string
    {
        return match ($mode) {
            self::READY => 'commercial-ready mode',
            self::LIVE => 'live mode',
            default => 'preparation mode',
        };
    }
}
