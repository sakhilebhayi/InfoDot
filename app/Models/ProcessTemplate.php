<?php

namespace App\Models;

use App\Support\Processes\ProcessShape;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Knowledge to execution, Phase 2: a ready-made process a business can copy and make its own. Each one is drafted from the knowledge library,
 * names its sources and is published by a reviewer before anyone sees it (owner decision 6, 2026-12-08). Using one copies it into a draft
 * process; nothing links back, so a business editing its copy never changes the template, and a template corrected later never changes a
 * business's process.
 *
 * @property string $slug
 * @property string $title
 * @property string $function
 * @property string $maturity
 * @property string|null $stage start, manage or grow
 * @property list<string>|null $platforms
 * @property list<array{name: string, unit: ?string, how: ?string}>|null $indicators
 * @property string $status
 * @property int $version
 * @property int $review_months
 * @property list<array{title: string, instructions: ?string, needs: ?string, role: ?string, due_days: ?int, approval: bool, level?: string}> $steps
 */
class ProcessTemplate extends Model
{
    public const IN_REVIEW = 'in_review';

    public const PUBLISHED = 'published';

    public const WITHDRAWN = 'withdrawn';

    /** The areas of a business the library is arranged by, in the order a business usually meets them. */
    public const FUNCTIONS = [
        'starting' => 'Starting and registering',
        'administration' => 'Administration',
        'finance' => 'Finance and accounting',
        'sales_marketing' => 'Sales and marketing',
        'customer_service' => 'Customer service',
        'hr' => 'People and HR',
        'recruitment' => 'Hiring and onboarding',
        'operations' => 'Operations',
        'procurement' => 'Buying and suppliers',
        'inventory' => 'Stock',
        'projects' => 'Projects',
        'documents' => 'Documents and records',
        'quality' => 'Quality',
        'risk' => 'Risk',
        'compliance' => 'Compliance and governance',
        'business_development' => 'Business development',
        'continuity' => 'Keeping the business running',
        'performance' => 'Performance',
        'succession' => 'Succession and growth',
        'creative' => 'Entertainment and creative industries',
        'trade' => 'Trades and technical services',
    ];

    public const MATURITY = [
        'getting_started' => 'Getting started',
        'growing' => 'Growing',
        'established' => 'Established',
    ];

    /** Where a business is in its life: Start, Manage or Grow. */
    public const STAGES = ProcessShape::STAGES;

    /** The words a reviewer can correct, with the label a reader sees, in reading order. */
    public const SECTIONS = [
        'purpose' => 'Why a business needs it',
        'trigger' => 'When it is used',
        'prerequisites' => 'Before you start',
        'required_information' => 'Information you need',
        'involved' => 'Who is involved',
        'approvers' => 'Who signs it off',
        'resources' => 'What you need',
        'duration' => 'How long it takes',
        'documents' => 'Documents to keep',
        'dot_tools' => 'Dot tools that can help',
        'expected_outcome' => 'What done looks like',
        'completion_criteria' => 'When it is complete',
        'measures' => 'How to tell it is working',
        'common_mistakes' => 'Common mistakes',
        'examples' => 'Examples',
        'scripts' => 'Words you can use',
        'troubleshooting' => 'If it is not working',
        'improvement' => 'How to do it better',
        'sources' => 'Sources',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['steps' => 'array', 'platforms' => 'array', 'indicators' => 'array', 'version' => 'integer', 'journey_level' => 'integer', 'review_months' => 'integer', 'reviewed_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param Builder<ProcessTemplate> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::PUBLISHED);
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    public function functionName(): string
    {
        return self::FUNCTIONS[$this->function] ?? ucfirst(str_replace('_', ' ', $this->function));
    }

    public function maturityName(): string
    {
        return self::MATURITY[$this->maturity] ?? ucfirst(str_replace('_', ' ', $this->maturity));
    }

    public function stageName(): string
    {
        return ProcessShape::STAGES[$this->stageKey()]['name'];
    }

    /** The stage it is filed under (start, manage or grow): its own, or the one its maturity implies. */
    public function stageKey(): string
    {
        if ($this->stage !== null && isset(ProcessShape::STAGES[$this->stage])) {
            return $this->stage;
        }

        return ProcessShape::STAGE_OF_MATURITY[$this->maturity] ?? 'manage';
    }

    /** The journey level's name, or null when the template has none yet. */
    public function journeyLevelName(): ?string
    {
        $level = ProcessShape::journeyLevel($this->journey_level);

        return $level === null ? null : $level.'. '.ProcessShape::JOURNEY_LEVELS[$level]['name'];
    }

    /**
     * The steps of the template at one level.
     *
     * @return list<array<string, mixed>>
     */
    public function stepsForLevel(string $level): array
    {
        return ProcessShape::stepsFor($this->steps, $level);
    }

    /** @return list<string> the non-empty lines of one section */
    public function lines(string $section): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) $this->getAttribute($section)))));
    }

    /**
     * The sources as name and address pairs. A line written "Name: https://..." splits at the last ": http"; a bare address keeps itself
     * as its name.
     *
     * @return list<array{name: string, url: ?string}>
     */
    public function sourceLinks(): array
    {
        return array_map(function (string $line): array {
            if (preg_match('~^(.*?):\s*(https?://\S+)$~u', $line, $m) === 1) {
                return ['name' => trim($m[1]) !== '' ? trim($m[1]) : $m[2], 'url' => $m[2]];
            }

            return preg_match('~^https?://\S+$~', $line) === 1 ? ['name' => $line, 'url' => $line] : ['name' => $line, 'url' => null];
        }, $this->lines('sources'));
    }
}
