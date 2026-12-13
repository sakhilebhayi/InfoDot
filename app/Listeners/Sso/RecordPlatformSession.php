<?php

namespace App\Listeners\Sso;

use App\Models\DotPlatform;
use App\Models\SsoPlatformSession;
use App\Models\User;
use Laravel\Passport\Events\AccessTokenCreated;

/**
 * Every issued access token marks the (user, platform) pair as signed in: the connected-platforms
 * view, platform health (last_authenticated_at) and back-channel logout targeting all read this.
 */
class RecordPlatformSession
{
    public function handle(AccessTokenCreated $event): void
    {
        if (! $event->userId) {
            return;
        }

        $platform = DotPlatform::findByClientId($event->clientId);

        // A person id with no account is not a sign-in worth recording. A switched-off platform still is: the token was issued, and
        // signing out everywhere must reach the platform if it is switched on again.
        if (! $platform || ! User::whereKey($event->userId)->exists()) {
            return;
        }

        SsoPlatformSession::updateOrCreate(
            ['user_id' => $event->userId, 'dot_platform_id' => $platform->id],
            ['last_issued_at' => now()],
        );

        $platform->forceFill(['last_authenticated_at' => now()])->save();
    }
}
