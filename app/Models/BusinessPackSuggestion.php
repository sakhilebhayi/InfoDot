<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone's suggestion to improve a pack, for the reviewers (R-76 P2). */
class BusinessPackSuggestion extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<BusinessPack, $this> */
    public function pack(): BelongsTo
    {
        return $this->belongsTo(BusinessPack::class, 'business_pack_id');
    }
}
