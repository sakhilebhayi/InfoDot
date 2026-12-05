<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One author edit, withdrawal or reinstatement, with the text as it was. Written once and never changed. */
class ContentChange extends Model
{
    public const UPDATED_AT = null;

    public const EDITED = 'edited';

    public const WITHDRAWN = 'withdrawn';

    public const REINSTATED = 'reinstated';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['before' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The change trail is append-only.'));
        static::deleting(fn () => throw new LogicException('The change trail is append-only.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
