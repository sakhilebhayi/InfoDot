<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per (user, platform) that has signed in through the identity provider. Powers the
 * connected-platforms view, platform health, and decides who gets a back-channel logout when the
 * central session ends (R-20 §10, §13).
 */
class SsoPlatformSession extends Model
{
    protected $guarded = [];

    protected $casts = ['last_issued_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<DotPlatform, $this> */
    public function platform(): BelongsTo
    {
        return $this->belongsTo(DotPlatform::class, 'dot_platform_id');
    }

    /**
     * The person has a sign-in on record for this platform, newer than the age a platform may act for them after
     * (connect.on_behalf_sign_in_days, at least a day). An inactive platform counts as no sign-in. Sign-out everywhere
     * removes the record.
     */
    public static function signedInRecently(User $person, string $slug): bool
    {
        $platform = DotPlatform::where('slug', $slug)->where('status', 'active')->first();

        return $platform !== null && self::where('user_id', $person->id)
            ->where('dot_platform_id', $platform->id)
            ->where('last_issued_at', '>=', now()->subDays(max(1, (int) config('connect.on_behalf_sign_in_days', 30))))
            ->exists();
    }
}
