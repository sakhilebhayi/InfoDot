<?php

namespace App\Services\Manage;

use App\Models\User;
use App\Services\Platforms\InfoDotFeature;

/** The management page of InfoDot itself. Open to the official account alone, with two-step sign-in, as the owner decided (2027-01-01). */
class ManageFeature extends InfoDotFeature
{
    public const KEY = 'manage_infodot';

    public function opensFor(?User $user): bool
    {
        return $user !== null && $user->isOfficialAccount() && $user->can('administer-platforms') && $this->available();
    }
}
