<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One enquiry to InfoDot, from the contact page. Saved before anything is emailed, so it is never lost.
 *
 * @property int $id
 * @property string $reference
 * @property string $status
 * @property string $department
 * @property string $routed_to
 */
class SupportEnquiry extends Model
{
    public const RECEIVED = 'received';

    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const AWAITING_USER = 'awaiting_user';

    public const RESOLVED = 'resolved';

    public const CLOSED = 'closed';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['first_response_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'last_activity_at' => 'datetime', 'mail_attempts' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** SUP-241205-K7Q2M9: the date and six characters that cannot be mistaken for one another. */
    public static function newReference(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = 'SUP-'.now()->format('ymd').'-'.$code;
        } while (self::where('reference', $reference)->exists());

        return $reference;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<SupportMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    /** What the person may see: never a staff note. @return HasMany<SupportMessage, $this> */
    public function publicMessages(): HasMany
    {
        return $this->messages()->where('internal', false);
    }

    /** @return HasMany<SupportAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class)->orderBy('id');
    }

    /** @return HasMany<SupportEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(SupportEvent::class)->orderBy('id');
    }

    public function departmentLabel(): string
    {
        return (string) config('support.departments.'.$this->department.'.label', Str::headline($this->department));
    }

    public function teamLabel(): string
    {
        return (string) config('support.departments.'.$this->department.'.team', 'General support');
    }

    public function statusLabel(): string
    {
        return (string) config('support.statuses.'.$this->status, Str::headline($this->status));
    }

    public function platformLabel(): ?string
    {
        if ($this->platform === null || $this->platform === '') {
            return null;
        }

        return match ($this->platform) {
            'ecosystem' => 'The wider Dot ecosystem',
            'infodot' => 'InfoDot',
            default => (string) (config('ecosystem.platforms.'.$this->platform.'.name') ?? Str::headline($this->platform)),
        };
    }

    /** The subject the person wrote, or one made from the department so every case has a title. */
    public function title(): string
    {
        return filled($this->subject) ? (string) $this->subject : $this->departmentLabel();
    }

    public function isOpenForReplies(): bool
    {
        return $this->status !== self::CLOSED;
    }

    /** Whole minutes from the enquiry to the first staff answer, or null before one. */
    public function minutesToFirstResponse(): ?int
    {
        return $this->first_response_at === null ? null : (int) $this->created_at->diffInMinutes($this->first_response_at);
    }

    public function minutesToResolution(): ?int
    {
        return $this->resolved_at === null ? null : (int) $this->created_at->diffInMinutes($this->resolved_at);
    }
}
