<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One stated link between two pieces of library content (business navigation N2). Filled by App\Services\Knowledge\LinkRecord.
 *
 * @property string $from_type
 * @property string $from_key
 * @property string $relation
 * @property string $to_type
 * @property string $to_key
 * @property string $basis
 * @property string $requirement
 * @property string|null $why
 * @property string|null $source_url
 * @property int $position
 */
class ContentLink extends Model
{
    public const PROCESS = 'process';

    public const QUESTION = 'question';

    public const GUIDE = 'guide';

    public const PLATFORM = 'platform';

    /** The thing linked to should be in place before the thing linked from. */
    public const BEFORE = 'before';

    public const NEXT = 'next';

    public const INSTEAD_OF = 'instead_of';

    public const USES = 'uses';

    /** A guide a process was drafted from. */
    public const SUPPORTS = 'supports';

    /** A question's answer is put to work with this process or guide. */
    public const ANSWERS = 'answers';

    public const RELATED = 'related';

    public const LAW = 'law';

    public const PRACTICE = 'practice';

    public const OPTIONAL = 'optional';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['position' => 'integer', 'removed_at' => 'datetime'];
    }

    /** @param  Builder<ContentLink>  $query */
    public function scopeStands(Builder $query): void
    {
        $query->whereNull('content_links.removed_at');
    }
}
