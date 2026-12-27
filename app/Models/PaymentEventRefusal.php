<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A signed payment event from Dot.Finance that InfoDot refused (commercial readiness C6). Kept for the admin money view; append-only.
 *
 * @property int $id
 * @property string|null $event_id
 * @property string $kind
 * @property string|null $type
 * @property string $reason
 * @property Carbon|null $created_at
 */
class PaymentEventRefusal extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** Record a refusal; never fails the request that is being refused. */
    public static function note(?string $eventId, string $kind, ?string $type, string $reason): void
    {
        try {
            self::create([
                'event_id' => $eventId === null ? null : mb_substr($eventId, 0, 100), 'kind' => mb_substr($kind, 0, 20),
                'type' => $type === null ? null : mb_substr($type, 0, 20), 'reason' => mb_substr($reason, 0, 200),
            ]);
        } catch (\Throwable) {
            // The log line beside each call still records it.
        }
    }
}
