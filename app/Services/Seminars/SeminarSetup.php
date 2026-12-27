<?php

namespace App\Services\Seminars;

use App\Models\Seminar;
use App\Models\SeminarHostAgreement;
use App\Models\SeminarPayoutAccount;
use App\Models\SeminarRegistration;
use App\Models\User;
use App\Models\UserNotice;
use App\Rules\Readable;
use App\Services\Earn\SellWhatYouKnow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refactoring Phase 2h, from SeminarService: a host creating, editing and publishing a seminar. Any verified person may host; a host can
 * have only a few upcoming published seminars; a price needs paid seminars on, a payout account and the accepted host agreement, and cannot
 * change once anyone has paid or is paying.
 */
final class SeminarSetup
{
    public function __construct(private readonly SeminarAudience $audience) {}

    /** @return array<string, mixed> validation rules for the host's form */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:140'],
            'summary' => ['required', 'string', 'max:280'],
            'description' => ['nullable', 'string', 'max:5000'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:'.config('seminars.min_duration_minutes', 15), 'max:'.config('seminars.max_duration_minutes', 480)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:'.config('seminars.max_capacity', 5000)],
            'delivery' => ['nullable', 'in:link,room,p2p'],
            // Only looked at for a small room: a link or room seminar can carry empty or zero values for these without being refused.
            'p2p_quality' => ['exclude_unless:delivery,p2p', 'nullable', 'in:audio,low,medium'],
            'p2p_uplink_kbps' => ['exclude_unless:delivery,p2p', 'nullable', 'integer', 'min:50', 'max:1000000'],
            'join_url' => ['nullable', 'url:https', 'max:500'],
            // Read by Capture first (`R1 250`, `1250,50`); the pattern then holds the range.
            'price' => ['nullable', new Readable('money'), 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
        ];
    }

    /** @return array<string, string> messages for rules() */
    public static function messages(): array
    {
        return ['price.regex' => 'A ticket price goes up to R9 999 999.99.'];
    }

    /** @param  array<string, mixed>  $data  validated by rules() */
    public function save(User $host, ?Seminar $seminar, array $data, bool $publish): Seminar
    {
        $starts = Carbon::parse($data['starts_at'], config('app.timezone'))->utc();
        $this->assertLead($starts);

        $delivery = in_array($data['delivery'] ?? 'link', ['room', 'p2p'], true) ? $data['delivery'] : 'link';
        $linkCheck = $this->checkedLink($seminar, $data, $delivery);

        return DB::transaction(function () use ($host, $seminar, $data, $publish, $starts, $delivery, $linkCheck) {
            User::whereKey($host->getKey())->lockForUpdate()->first();

            if ($seminar !== null && $seminar->status === Seminar::CANCELLED) {
                throw ValidationException::withMessages(['title' => 'A cancelled seminar cannot be edited.']);
            }

            $willBePublished = $publish || ($seminar?->isPublished() ?? false);

            if ($willBePublished && ! ($seminar?->isPublished() ?? false)) {
                $this->assertRoomToPublish($host);
            }

            $p2pPlan = $this->deliveryPlan($delivery, $data);

            $priceCents = $this->priceFrom($host, $data['price'] ?? null);
            $this->assertPriceChangeAllowed($seminar, $priceCents);

            if ($seminar !== null && $seminar->join_url !== ($delivery === 'link' ? $data['join_url'] : null)) {
                DB::table('seminar_link_reports')->where('seminar_id', $seminar->id)->delete();   // the host fixed the link: start counting again
            }

            $before = $seminar?->starts_at;
            $attrs = $this->attributes($data, $starts, $delivery, $priceCents, $p2pPlan, $linkCheck, $willBePublished);
            $seminar = $seminar === null ? Seminar::create($attrs + ['host_id' => $host->id]) : tap($seminar)->update($attrs);

            if ($before !== null && ! $before->equalTo($starts) && $seminar->isPublished()) {
                $this->audience->tell(UserNotice::SEMINAR_CHANGED, $seminar, 'changed:'.$starts->timestamp);
            }

            return $seminar;
        });
    }

    /**
     * A typed link is checked before it is accepted: a made-up or mistyped one is the commonest reason nobody can join. The check makes
     * network calls (DNS and up to four requests of several seconds), so it runs BEFORE the transaction: inside it, a slow link held the
     * host's row lock and a PHP worker for the whole time. Null when there is no new link to check.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function checkedLink(?Seminar $seminar, array $data, string $delivery): ?array
    {
        $linkCheck = null;

        if ($delivery === 'link' && filled($data['join_url'] ?? null) && ($seminar === null || $seminar->join_url !== ($data['join_url'] ?? null) || $seminar->join_url_status === null)) {
            $linkCheck = app(MeetingLinkCheck::class)->check((string) $data['join_url']);

            if ($linkCheck['status'] === 'bad') {
                throw ValidationException::withMessages(['join_url' => $linkCheck['message']]);
            }
        }

        return $linkCheck;
    }

    /**
     * The way people will join is available, and has what it needs: a small room needs a tested connection fast enough for the chosen
     * quality, an InfoDot room needs rooms switched on, and a link seminar needs its link. Returns the small room's plan, or null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function deliveryPlan(string $delivery, array $data): ?array
    {
        $p2pPlan = null;
        if ($delivery === 'p2p') {
            if (! config('seminars.p2p.enabled')) {
                throw ValidationException::withMessages(['delivery' => 'Small rooms are not available yet. Use your own meeting link.']);
            }
            if (blank($data['p2p_quality'] ?? null) || blank($data['p2p_uplink_kbps'] ?? null)) {
                throw ValidationException::withMessages(['p2p_uplink_kbps' => 'Test your connection first, so we can tell you how many people the room can hold.']);
            }
            $p2pPlan = P2pCapacity::plan((int) $data['p2p_uplink_kbps'], (string) $data['p2p_quality']);
            if (! $p2pPlan['usable']) {
                throw ValidationException::withMessages(['p2p_quality' => 'Your connection is too slow for '.$p2pPlan['label'].'. Choose a lighter quality, such as audio only.']);
            }
        }
        if ($delivery === 'room' && ! config('seminars.video.enabled')) {
            throw ValidationException::withMessages(['delivery' => 'InfoDot rooms are not available yet. Use your own meeting link.']);
        }
        if ($delivery === 'link' && blank($data['join_url'] ?? null)) {
            throw ValidationException::withMessages(['join_url' => 'Add your meeting link, or choose an InfoDot room.']);
        }

        return $p2pPlan;
    }

    /**
     * What is saved on the seminar row.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $p2pPlan
     * @param  array<string, mixed>|null  $linkCheck
     * @return array<string, mixed>
     */
    private function attributes(array $data, Carbon $starts, string $delivery, ?int $priceCents, ?array $p2pPlan, ?array $linkCheck, bool $willBePublished): array
    {
        return [
            'price_cents' => $priceCents, 'currency' => $priceCents ? config('seminars.paid.currency', 'ZAR') : null,
            'title' => $data['title'], 'summary' => $data['summary'], 'description' => $data['description'] ?? null,
            'topic_id' => $data['topic_id'] ?? null, 'starts_at' => $starts, 'duration_minutes' => (int) $data['duration_minutes'],
            'capacity' => $p2pPlan ? min($p2pPlan['capacity'], (int) ($data['capacity'] ?? $p2pPlan['capacity'])) : (isset($data['capacity']) ? (int) $data['capacity'] : null),
            'join_url' => $delivery === 'link' ? $data['join_url'] : null, 'delivery' => $delivery,
            ...($linkCheck ? ['join_url_status' => $linkCheck['status'], 'join_url_checked_at' => now()] : ($delivery === 'link' ? [] : ['join_url_status' => null, 'join_url_checked_at' => null])),
            'p2p_quality' => $p2pPlan ? $data['p2p_quality'] : null, 'p2p_uplink_kbps' => $p2pPlan ? (int) $data['p2p_uplink_kbps'] : null,
            'status' => $willBePublished ? Seminar::PUBLISHED : Seminar::DRAFT,
        ];
    }

    /** Parses the host's price. Null (free) unless paid seminars are on, the host has a payout account and the amount is within bounds. */
    private function priceFrom(User $host, mixed $price): ?int
    {
        if ($price === null || trim((string) $price) === '' || (float) $price == 0.0) {
            return null;
        }

        if (! config('seminars.paid.enabled')) {
            throw ValidationException::withMessages(['price' => 'Paid seminars are not available yet.']);
        }

        // R-76 P4: once Sell what you know is open, charging needs work someone else accepted or verified.
        if ($why = app(SellWhatYouKnow::class)->whyNotCharge($host)) {
            throw ValidationException::withMessages(['price' => $why]);
        }

        if (! SeminarPayoutAccount::where('user_id', $host->id)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['price' => 'Set up where your earnings are paid before you charge for a seminar.']);
        }

        if (! config('seminars.paid.agreement_approved')) {
            throw ValidationException::withMessages(['price' => 'Paid seminars open once the host agreement has been approved. We will tell you.']);
        }

        if (! SeminarHostAgreement::where('user_id', $host->id)->where('version', config('seminars.paid.agreement_version', 'v1'))->exists()) {
            throw ValidationException::withMessages(['price' => 'Read and accept the host agreement (on the page where you set up payouts) before you charge for a seminar.']);
        }

        $cents = (int) round(((float) $price) * 100);
        [$min, $max] = [(int) config('seminars.paid.min_price_cents', 500), (int) config('seminars.paid.max_price_cents', 5000000)];

        if ($cents < $min || $cents > $max) {
            throw ValidationException::withMessages(['price' => 'The price must be between '.Seminar::money($min).' and '.Seminar::money($max).'.']);
        }

        return $cents;
    }

    /** Once anyone has paid or is paying, the price cannot change under them. */
    private function assertPriceChangeAllowed(?Seminar $seminar, ?int $newCents): void
    {
        if ($seminar === null || $seminar->price_cents === $newCents) {
            return;
        }

        if (SeminarRegistration::where('seminar_id', $seminar->id)->whereIn('payment_status', ['pending', 'paid', 'partially_refunded'])->exists()) {
            throw ValidationException::withMessages(['price' => 'People have already bought or started buying tickets, so the price cannot change.']);
        }
    }

    private function assertLead(Carbon $starts): void
    {
        if ($starts->lt(now()->addMinutes((int) config('seminars.min_lead_minutes', 60)))) {
            throw ValidationException::withMessages(['starts_at' => 'A seminar must start at least '.config('seminars.min_lead_minutes', 60).' minutes from now.']);
        }
    }

    private function assertRoomToPublish(User $host): void
    {
        $upcoming = Seminar::where('host_id', $host->id)->where('status', Seminar::PUBLISHED)->get()->reject->hasEnded()->count();
        $max = (int) config('seminars.max_upcoming_per_host', 5);

        if ($upcoming >= $max) {
            throw ValidationException::withMessages(['title' => "You already have $max upcoming seminars. Wait for one to finish or cancel one first."]);
        }
    }
}
