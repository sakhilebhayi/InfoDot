<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One message in an enquiry's thread, or a staff note (`internal`, never shown to the person). */
class SupportMessage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'emailed_at' => 'datetime'];
    }

    /** @return BelongsTo<SupportEnquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(SupportEnquiry::class, 'support_enquiry_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /** @return HasMany<SupportAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class);
    }
}
