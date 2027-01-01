<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One decision of the official account about following a member up. A new decision is a new row, so the rows are their own history. It
 * belongs to the stage the member was at: once they move on, they are looked at afresh.
 *
 * @property int $user_id
 * @property string $stage
 * @property string $status
 */
class MemberFollowUp extends Model
{
    public const UPDATED_AT = null;

    public const TO_DO = 'to_do';

    public const CONTACTED = 'contacted';

    public const DONE = 'done';

    public const LEAVE_ALONE = 'leave_alone';

    public const STATUSES = [self::TO_DO => 'To do', self::CONTACTED => 'Contacted', self::DONE => 'Done', self::LEAVE_ALONE => 'Leave alone'];

    protected $guarded = [];
}
