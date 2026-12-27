<?php

namespace App\Services\Commercial;

use App\Models\PlatformCatalogueEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The commercial settings an administrator sets from admin (commercial readiness C3): free places per company, the price of one
 * extra licence per month and per year, the currency, and the grace days after a failed payment or a shortfall.
 *
 * Each save is one row in the append-only admin audit trail (subject `commercial`, key `settings`) holding the whole set, so the
 * latest row is what is in force and every earlier row says who changed what, when and why. Until an administrator saves for the
 * first time the server's values (config/licensing.php and its LICENCE_* settings) apply unchanged, so deploying this changes nothing:
 * today's rule of three free places stays until someone changes it here.
 *
 * Setting a price never sells anything by itself: nothing can be bought until InfoDot is in live mode (CommercialMode).
 */
class CommercialSettings
{
    public const KEY = 'settings';

    public const FREE_SEATS = 'free_seats';

    public const MONTHLY_PRICE = 'monthly_price_cents';

    public const YEARLY_PRICE = 'yearly_price_cents';

    public const CURRENCY = 'currency';

    public const GRACE_DAYS = 'grace_days';

    public const FIELDS = [self::FREE_SEATS, self::MONTHLY_PRICE, self::YEARLY_PRICE, self::CURRENCY, self::GRACE_DAYS];

    /** The currencies a price may be set in. The selling business sells in rand. */
    public const CURRENCIES = ['ZAR'];

    /** @var array<string, mixed>|null the latest saved set, read once per request */
    private ?array $saved = null;

    private bool $loaded = false;

    /**
     * The settings in force: what an administrator saved last, or the server's values where nothing was saved.
     *
     * @return array{free_seats: int, monthly_price_cents: ?int, yearly_price_cents: ?int, currency: ?string, grace_days: int}
     */
    public function all(): array
    {
        $saved = $this->saved() ?? [];
        $defaults = $this->defaults();
        $value = fn (string $field) => array_key_exists($field, $saved) ? $saved[$field] : $defaults[$field];

        return [
            self::FREE_SEATS => max(0, (int) $value(self::FREE_SEATS)),
            self::MONTHLY_PRICE => self::cents($value(self::MONTHLY_PRICE)),
            self::YEARLY_PRICE => self::cents($value(self::YEARLY_PRICE)),
            self::CURRENCY => filled($value(self::CURRENCY)) ? (string) $value(self::CURRENCY) : null,
            self::GRACE_DAYS => max(1, (int) $value(self::GRACE_DAYS)),
        ];
    }

    public function freeSeats(): int
    {
        return $this->all()[self::FREE_SEATS];
    }

    /** The price of one extra licence for this billing interval ('month' or 'year'), in cents, or null when none is set. */
    public function unitPrice(string $interval): ?int
    {
        return $this->all()[$interval === 'year' ? self::YEARLY_PRICE : self::MONTHLY_PRICE];
    }

    public function currency(): ?string
    {
        return $this->all()[self::CURRENCY];
    }

    public function graceDays(): int
    {
        return $this->all()[self::GRACE_DAYS];
    }

    /** Whether an administrator has saved settings here, so the server's values no longer apply. */
    public function savedHere(): bool
    {
        return $this->saved() !== null;
    }

    /**
     * The server's values, used until the first save.
     *
     * @return array{free_seats: mixed, monthly_price_cents: mixed, yearly_price_cents: mixed, currency: mixed, grace_days: mixed}
     */
    public function defaults(): array
    {
        return [
            self::FREE_SEATS => config('licensing.included_seats', 3),
            self::MONTHLY_PRICE => config('licensing.price.amount_minor_units'),
            self::YEARLY_PRICE => config('licensing.price.annual_amount_minor_units'),
            self::CURRENCY => config('licensing.price.currency'),
            self::GRACE_DAYS => config('licensing.grace_days', 14),
        ];
    }

    /**
     * An administrator saves a new set. Lowering the included places needs "lower included places" typed, because companies above the new
     * number start their grace days; nobody is removed either way.
     *
     * @param  array{free_seats: int, monthly_price_cents: ?int, yearly_price_cents: ?int, currency: ?string, grace_days: int}  $next
     * @return list<string> the fields that changed
     *
     * @throws CommercialRefused
     */
    public function change(User $actor, array $next, string $reason, string $confirmation = ''): array
    {
        Gate::forUser($actor)->authorize('administer-platforms');

        return Cache::lock('commercial-settings-change', 10)->block(5, fn () => DB::transaction(function () use ($actor, $next, $reason, $confirmation) {
            $this->forget();
            $before = $this->all();
            $after = array_intersect_key($next, array_flip(self::FIELDS)) + $before;

            if (($after[self::MONTHLY_PRICE] !== null || $after[self::YEARLY_PRICE] !== null) && $after[self::CURRENCY] === null) {
                throw new CommercialRefused('Choose the currency the price is in. Nothing was changed.');
            }

            if ($after[self::YEARLY_PRICE] !== null && $after[self::MONTHLY_PRICE] === null) {
                throw new CommercialRefused('Set the monthly price before a yearly one: yearly billing is offered next to monthly. Nothing was changed.');
            }

            $changed = array_values(array_filter(self::FIELDS, fn (string $field) => $before[$field] !== $after[$field]));

            if ($changed === []) {
                throw new CommercialRefused('These are the settings already in force. Nothing was changed.');
            }

            if ($after[self::FREE_SEATS] < $before[self::FREE_SEATS] && Str::lower(trim($confirmation)) !== 'lower included places') {
                throw new CommercialRefused('Lowering the included places puts companies above the new number into their grace days. Type "lower included places" to confirm. Nothing was changed.');
            }

            PlatformCatalogueEvent::create([
                'actor_id' => $actor->id, 'subject_type' => CommercialMode::SUBJECT, 'subject_key' => self::KEY, 'type' => 'settings_changed',
                'before' => array_intersect_key($before, array_flip($changed)), 'after' => $after,
                'reason' => Str::limit($reason, 250, ''), 'created_at' => now(),
            ]);

            $this->forget();

            return $changed;
        }));
    }

    /** Forget the set read for this request, so the next read sees the database again. */
    public function forget(): void
    {
        $this->saved = null;
        $this->loaded = false;
    }

    /** @return array<string, mixed>|null */
    private function saved(): ?array
    {
        if (! $this->loaded) {
            $after = PlatformCatalogueEvent::where('subject_type', CommercialMode::SUBJECT)->where('subject_key', self::KEY)->orderByDesc('id')->first()?->getAttribute('after');
            $this->saved = is_array($after) ? $after : null;
            $this->loaded = true;
        }

        return $this->saved;
    }

    private static function cents(mixed $value): ?int
    {
        return filled($value) && (int) $value > 0 ? (int) $value : null;
    }
}
