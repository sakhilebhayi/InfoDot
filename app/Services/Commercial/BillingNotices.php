<?php

namespace App\Services\Commercial;

use App\Mail\LicenceNotice;
use App\Models\LicenceBatch;
use App\Models\LicenceNoticeSent;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Services\Licensing\SeatLedger;
use App\Support\TeamRoles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Billing messages raised by a licence payment event Finance signed (commercial readiness C5): a payment received, a renewal paid and a
 * cancellation. A failed payment and a refund already have their reminder (LicenceReminders), so they are not told twice.
 *
 * Each goes to the company's owner and administrators, by email and in the app, once per event (recorded in `licence_notices_sent`
 * before anything is sent). Until InfoDot is live, only a listed test address is told (BillingTestRecipients); everyone else is skipped
 * and the skip logged. A message that fails is logged and never fails the payment event that raised it.
 */
class BillingNotices
{
    public const PAID = 'paid';

    public const RENEWED = 'renewed';

    public const CANCELLED = 'cancelled';

    public const TYPES = [self::PAID, self::RENEWED, self::CANCELLED];

    public function __construct(private readonly BillingTestRecipients $recipients, private readonly InAppNotices $notices) {}

    /** @return int how many people were told */
    public function onBatchEvent(string $type, Team $team, LicenceBatch $batch, ?int $amountMinor, string $eventId): int
    {
        if (! in_array($type, self::TYPES, true) || ($type === self::CANCELLED && $batch->status !== LicenceBatch::ACTIVE && $batch->status !== LicenceBatch::GRACE)) {
            return 0;
        }

        try {
            LicenceNoticeSent::create(['team_id' => $team->getKey(), 'kind' => 'billing_'.$type, 'ref' => mb_substr($eventId, 0, 120), 'sent_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return 0;
        }

        [$heading, $lines, $closing] = $this->words($type, $team, $batch, $amountMinor);
        $told = 0;

        foreach ($this->people($team) as $user) {
            if (! $this->recipients->allows($user, 'billing_'.$type)) {
                continue;
            }

            try {
                Mail::to($user->email)->send(new LicenceNotice($heading, $lines, $team, $user, $closing));
                $this->notices->record(UserNotice::LICENCE_BILLING, $user, 'business', (int) $team->getKey(), 'lb:'.$type.':'.$batch->getKey().':'.mb_substr($eventId, 0, 60));
                $told++;
            } catch (Throwable $e) {
                Log::error('billing.message_failed', ['category' => 'mail', 'team' => $team->getKey(), 'kind' => 'billing_'.$type, 'user_id' => $user->getKey(), 'reason' => class_basename($e)]);
            }
        }

        return $told;
    }

    /** The words an in-app billing notice shows, from its reference "lb:{type}:{batch}:{event}". */
    public static function describe(string $ref, Team $team, string $name): array
    {
        [, $type] = array_pad(explode(':', $ref), 2, null);
        $text = match ($type) {
            self::PAID => "The licence payment for $name was received and the licences are active.",
            self::RENEWED => "The licences for $name were renewed and paid.",
            self::CANCELLED => "Licences for $name will not renew. They stay active until the end of the period already paid.",
            default => "A billing change for $name.",
        };

        return ['text' => $text, 'url' => route('teams.show', $team->getKey()).'#seats'];
    }

    /** @return array{0: string, 1: list<string>, 2: string} */
    private function words(string $type, Team $team, LicenceBatch $batch, ?int $amountMinor): array
    {
        $users = $batch->quantity === 1 ? '1 extra user licence' : $batch->quantity.' extra user licences';
        $until = $batch->period_end?->copy()->timezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('j F Y');
        $amount = SeatLedger::formatMoney($amountMinor, $batch->currency);
        $paid = $amount !== null ? "We received the payment of $amount. Dot.Finance issues the tax invoice for it." : 'We received the payment. Dot.Finance issues the tax invoice for it.';
        $closing = 'You can see every licence, payment and invoice from the link above.';

        return match ($type) {
            self::PAID => ['Your licences are active', [$users.' are now active'.($until ? ', until '.$until : '').'.', $paid], $closing],
            self::RENEWED => ['Your licences were renewed', [$users.' were renewed'.($until ? ' and now run until '.$until : '').'.', $paid], $closing],
            default => ['Your licences will not renew', [$users.' will not renew.'.($until ? ' They stay active until '.$until.', then end.' : ''), 'Nobody loses access before then, and nobody is removed from the company.'], 'If this was a mistake, the owner can buy licences again from the link above.'],
        };
    }

    /** @return list<User> the owner and the administrators */
    private function people(Team $team): array
    {
        $to = [];

        if ($team->owner instanceof User) {
            $to[$team->owner->getKey()] = $team->owner;
        }

        foreach ($team->users as $member) {
            /** @var User $member */
            if (TeamRoles::normalise($member->membership->role ?? null) === TeamRoles::ADMIN) {
                $to[$member->getKey()] = $member;
            }
        }

        return array_values($to);
    }
}
