<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file sent with an enquiry. Kept on the private disk under a random name; only the person it came from and staff can fetch it. */
class SupportAttachment extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<SupportEnquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(SupportEnquiry::class, 'support_enquiry_id');
    }

    public function path(): string
    {
        return 'support/'.$this->stored_name;
    }
}
