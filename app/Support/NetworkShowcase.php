<?php

namespace App\Support;

use App\Models\Attachment;
use App\Models\Team;
use App\Models\User;
use App\Services\Demo\DemoRegistry;
use Illuminate\Support\Collection;

/**
 * The businesses shown under "How InfoDot works", point 4 (owner, 2026-12-12): the ones the owner named first, then the listed businesses
 * whose profiles are closest to complete. Only businesses the viewer may already see in the directory are ever shown, never a demonstration
 * business, and never InfoDot's own listing.
 */
final class NetworkShowcase
{
    /** @return Collection<int, Team> */
    public static function for(?User $viewer): Collection
    {
        $featured = array_values(array_filter((array) config('homepage.network_featured', []), 'is_string'));
        $limit = max(1, (int) config('homepage.network_limit', 6));
        $min = (float) config('homepage.network_min_complete', 0.75);
        $official = User::query()->where('email', (string) config('knowledge.official.email'))->value('id');
        $demo = app(DemoRegistry::class);

        $listed = Team::query()->listedFor($viewer)->with(['profile', 'logo'])
            ->when($official !== null, fn ($q) => $q->where('user_id', '!=', $official))
            ->orderBy('id')->limit(500)->get()
            ->reject(fn (Team $team): bool => $demo->isDemoTeam($team));

        $named = collect($featured)->map(fn (string $uuid) => $listed->firstWhere('uuid', $uuid))->filter();
        $rest = $listed->reject(fn (Team $team): bool => in_array($team->uuid, $featured, true))
            ->map(fn (Team $team): array => [$team, self::completeness($team)])
            ->filter(fn (array $pair): bool => $pair[1] >= $min)
            ->sortByDesc(fn (array $pair): float => $pair[1])
            ->map(fn (array $pair): Team => $pair[0]);

        return $named->concat($rest)->take($limit)->values();
    }

    /** The share of a business's public profile that is filled in, from 0 to 1. */
    public static function completeness(Team $team): float
    {
        $p = $team->profile;
        $checks = [
            filled($p?->description),
            filled($p?->trading_name),
            filled($p?->location),
            filled($p?->regions),
            filled($p?->products_services),
            filled($p?->industries_served),
            filled($p?->category) || filled($p?->industry) || (filled($team->industry) && $team->industry !== 'general'),
            filled($p?->business_type),
            filled($p?->size) || filled($p?->size_band),
            filled($p?->website) || filled($p?->contact_email) || filled($p?->contact_phone),
            $team->logo instanceof Attachment && $team->logo->onDisk(),
        ];

        return count(array_filter($checks)) / count($checks);
    }
}
