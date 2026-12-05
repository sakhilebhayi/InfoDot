<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasMentions;
use App\Models\Concerns\IsModerated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property Carbon|null $accepted_at
 * @property Carbon|null $withdrawn_at
 * @property Carbon|null $edited_at
 */
class Answer extends Model
{
    use HasAttachments;
    use HasMentions;
    use IsModerated;
    use SoftDeletes;

    public const PUBLISHED = 'published';

    public const FLAGGED = 'flagged';

    public const REMOVED = 'removed';

    protected $fillable = ['question_id', 'user_id', 'body', 'body_hash', 'status', 'is_self_answer'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'is_self_answer' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $a) => $a->uuid ??= (string) Str::uuid());
    }

    /** Normalised so that spacing and case tricks do not make the same answer look new. */
    public static function hashBody(string $body): string
    {
        return hash('sha256', mb_strtolower(preg_replace('/\s+/u', ' ', trim($body))));
    }

    /**
     * Existing solutions offered with this answer (R-16): references to the originals, drawn as cards.
     *
     * @return HasMany<SolutionRecommendation, $this>
     */
    public function recommendations(): HasMany
    {
        return $this->hasMany(SolutionRecommendation::class, 'answer_id');
    }

    /** @return BelongsTo<Questions, $this> */
    public function question(): BelongsTo
    {
        // Unscoped on purpose: who may see the question is decided explicitly by AnswerService::canSee().
        return $this->belongsTo(Questions::class, 'question_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function reference(): string
    {
        return 'infodot:answer:'.$this->id;
    }
}
