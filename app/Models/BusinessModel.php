<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How a verified InfoDot business started, published by its own choice so someone elsewhere can start the same (R-76 P5). Figures are the
 * business's own, shown as reported. Reviewed before publishing; the owner can withdraw it at any time.
 *
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property \Illuminate\Support\Carbon|null $published_at
 */
class BusinessModel extends Model
{
    public const SECTIONS = [
        'what_they_sell' => 'What they sell',
        'startup_costs' => 'What it cost to start',
        'where_they_buy' => 'Where they buy',
        'first_month' => 'Their first month, as they reported it',
        'lessons' => 'What they would do differently',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<BusinessModelCopy, $this> */
    public function copies(): HasMany
    {
        return $this->hasMany(BusinessModelCopy::class);
    }
}
