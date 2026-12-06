<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A ready-made small business someone can start this week (R-76 P2): the offer, who buys it, an example price range, what you need, a
 * first-customer script, templates, legal and tax notes and a first-R1 000 plan. Nobody sees a pack until a reviewer publishes it.
 *
 * @property string $slug
 * @property string $status
 * @property list<string> $skills
 * @property list<string> $enjoys
 * @property list<string> $tools
 */
class BusinessPack extends Model
{
    /** The idea finder's highest budget answer, in cents. A pack above it shows "More than" instead of a figure. */
    public const TOP_BUDGET_BAND_CENTS = 200000;

    public const IN_REVIEW = 'in_review';

    public const PUBLISHED = 'published';

    public const WITHDRAWN = 'withdrawn';

    public const STARTS_WITH = ['phone' => 'A phone', 'laptop' => 'A laptop', 'skill' => 'A skill you already have'];

    public const PLACES = ['online' => 'Online', 'local' => 'In your town', 'both' => 'Online or in your town'];

    /** The editable words of a pack, in the order a reader meets them. */
    public const SECTIONS = [
        'steps' => 'Step by step',
        'who_buys' => 'Who buys it',
        'price_note' => 'What people charge',
        'needs' => 'What you need',
        'first_customer' => 'Your first customer',
        'templates' => 'Templates',
        'legal_tax' => 'Legal and tax',
        'first_1000' => 'Your first R1 000',
        'sources' => 'Sources and further reading',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['skills' => 'array', 'enjoys' => 'array', 'tools' => 'array', 'reviewed_at' => 'datetime', 'published_at' => 'datetime',
            'budget_cents' => 'integer', 'hours_per_week' => 'integer', 'version' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param Builder<BusinessPack> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::PUBLISHED);
    }

    /** @return HasMany<BusinessPackRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(BusinessPackRating::class);
    }

    /** @return HasMany<BusinessPackSuggestion, $this> */
    public function suggestions(): HasMany
    {
        return $this->hasMany(BusinessPackSuggestion::class);
    }

    /** @return list<string> the lines of one section */
    public function lines(string $section): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) $this->getAttribute($section)))));
    }

    /** The first three steps, for the idea finder's answer. */
    public function firstSteps(): array
    {
        return array_slice($this->lines('first_1000'), 0, 3);
    }

    public function costToStart(): string
    {
        if ($this->needsMoreThanTheTopBand()) {
            return 'More than '.Gig::money(self::TOP_BUDGET_BAND_CENTS).' to start: read what you need before you begin';
        }

        return $this->budget_cents === 0 ? 'Nothing to start, beyond what you already have' : 'About '.Gig::money($this->budget_cents).' to start';
    }

    /** A pack whose real start cost is above the idea finder's highest band (a vehicle, a licence, a fitted kitchen): no figure is promised. */
    public function needsMoreThanTheTopBand(): bool
    {
        return $this->budget_cents > self::TOP_BUDGET_BAND_CENTS;
    }

    /** The short label on a card and the pack's facts. */
    public function budgetLabel(): string
    {
        if ($this->needsMoreThanTheTopBand()) {
            return 'More than '.Gig::money(self::TOP_BUDGET_BAND_CENTS);
        }

        return $this->budget_cents === 0 ? 'R0 extra' : 'About '.Gig::money($this->budget_cents);
    }

    /** The Dot platforms in this pack's kit, as their catalogue names. */
    public function toolNames(): array
    {
        return array_values(array_filter(array_map(fn (string $k) => config('ecosystem.platforms.'.$k.'.name') ?? ('Dot.'.ucfirst($k)), (array) $this->tools)));
    }
}
