<?php

namespace App\Services\Commercial;

use App\Models\PlatformCatalogueEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Who may receive a billing message before InfoDot takes money (commercial readiness C5).
 *
 * Until the commercial mode is live, a licence or billing email or notice goes only to an address on this list, which a platform
 * administrator keeps in admin. Everyone else is skipped, and each skip is logged with the reason (never the address). The list starts
 * empty, so deploying this sends nothing to anyone until an administrator adds a test address. In live mode the list no longer applies.
 *
 * Each save is one row in the append-only admin audit trail (subject `commercial`, key `test_recipients`), so the latest row is the list
 * in force and earlier rows say who changed it, when and why.
 */
class BillingTestRecipients
{
    public const KEY = 'test_recipients';

    public const MAX = 10;

    /** @var list<string>|null */
    private ?array $saved = null;

    public function __construct(private readonly CommercialMode $mode) {}

    /** @return list<string> */
    public function all(): array
    {
        if ($this->saved === null) {
            $after = PlatformCatalogueEvent::where('subject_type', CommercialMode::SUBJECT)->where('subject_key', self::KEY)->orderByDesc('id')->first()?->getAttribute('after');
            $this->saved = is_array($after) && is_array($after['emails'] ?? null) ? array_values(array_map('strval', $after['emails'])) : [];
        }

        return $this->saved;
    }

    /** Whether a billing message may go to this person now: always in live mode, otherwise only to a listed test address. */
    public function allows(?User $user, string $kind): bool
    {
        if ($user === null || blank($user->email)) {
            return false;
        }

        if ($this->mode->isLive()) {
            return true;
        }

        if (in_array(Str::lower(trim((string) $user->email)), $this->all(), true)) {
            return true;
        }

        Log::info('billing.message_held', ['category' => 'mail', 'kind' => $kind, 'user_id' => $user->getKey(), 'reason' => 'not_live_and_not_a_test_recipient']);

        return false;
    }

    /**
     * Replace the list. Addresses are trimmed, lower-cased and de-duplicated.
     *
     * @param  list<string>  $emails
     * @return list<string> the list now in force
     */
    public function change(User $actor, array $emails, string $reason): array
    {
        Gate::forUser($actor)->authorize('administer-platforms');

        $next = array_values(array_unique(array_filter(array_map(fn ($e) => Str::lower(trim((string) $e)), $emails), fn ($e) => $e !== '')));

        if (count($next) > self::MAX) {
            throw new CommercialRefused('At most '.self::MAX.' test addresses. Nothing was changed.');
        }

        foreach ($next as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new CommercialRefused('"'.Str::limit($email, 60).'" is not an email address. Nothing was changed.');
            }
        }

        return Cache::lock('commercial-test-recipients-change', 10)->block(5, fn () => DB::transaction(function () use ($actor, $next, $reason) {
            $this->saved = null;
            $before = $this->all();

            if ($before === $next) {
                throw new CommercialRefused('This is the list already in force. Nothing was changed.');
            }

            PlatformCatalogueEvent::create([
                'actor_id' => $actor->id, 'subject_type' => CommercialMode::SUBJECT, 'subject_key' => self::KEY, 'type' => 'test_recipients_changed',
                'before' => ['emails' => $before], 'after' => ['emails' => $next], 'reason' => Str::limit($reason, 250, ''), 'created_at' => now(),
            ]);

            $this->saved = null;

            return $next;
        }));
    }
}
