<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One edition of the Business Growth Digest (owner brief 2026-12-15). Published means approved and past its send time; a draft past its
 * send time is skipped. See docs/programme/growth-digest/PHASE1_AUDIT.md.
 *
 * @property Carbon $send_at
 * @property Carbon|null $approved_at
 */
class DigestEdition extends Model
{
    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    /** The sections, in the order an edition reads (brief §5). The opening is the edition's own field. */
    public const SECTIONS = [
        'main' => ['name' => 'The main story', 'hint' => 'One valuable piece of business information.', 'required' => true],
        'useful' => ['name' => 'Something useful', 'hint' => 'A process, template, answer or tool to use now.', 'required' => false],
        'happening' => ['name' => "What's happening", 'hint' => 'Something live on InfoDot or a Dot platform. Never something planned.', 'required' => false],
        'action' => ['name' => 'Take action', 'hint' => 'The one link to carry on, on InfoDot.', 'required' => true],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['send_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<DigestSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(DigestSection::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @param  Builder<DigestEdition>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::APPROVED)->where('send_at', '<=', now());
    }

    public function section(string $kind): ?DigestSection
    {
        return $this->sections->firstWhere('kind', $kind);
    }

    public function themeName(): string
    {
        return (string) (config('digest.themes.'.$this->theme.'.name') ?? $this->theme);
    }

    public function isPublished(): bool
    {
        return $this->status === self::APPROVED && $this->send_at->isPast();
    }

    /** draft, approved (waiting for its time), published or skipped */
    public function state(): string
    {
        return match (true) {
            $this->status === self::APPROVED => $this->send_at->isPast() ? 'published' : 'approved',
            default => $this->send_at->isPast() ? 'skipped' : 'draft',
        };
    }

    /** @return list<string> what still stops approval, in words */
    public function missing(): array
    {
        $out = [];
        if (blank($this->opening)) {
            $out[] = 'the opening';
        }
        $main = $this->section('main');
        if ($main === null || blank($main->heading) || blank($main->body)) {
            $out[] = 'the main story';
        }
        $action = $this->section('action');
        if ($action === null || blank($action->link_url) || blank($action->link_label)) {
            $out[] = 'the take-action link';
        }

        return $out;
    }
}
