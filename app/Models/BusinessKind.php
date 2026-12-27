<?php

namespace App\Models;

use App\Support\BusinessKinds;
use App\Support\Industry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guided onboarding G1: a kind of business a company says it is (a key of database/journey/kinds.php), one of them its main one. When its
 * kind is not in the list, kind is null and `words` keeps what the person typed, so the list can grow from what people ask for.
 *
 * @property int $id
 * @property int $team_id
 * @property string|null $kind
 * @property bool $main
 * @property string|null $words
 * @property int|null $chosen_by
 */
class BusinessKind extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['main' => 'boolean'];
    }

    /** The most kinds one business may say it is. */
    public const MOST = 3;

    /** Adds a kind to a business; the first one is its main one. The industry is filled only when the business gave none itself. */
    public static function choose(Team $team, User $user, string $kind): void
    {
        DB::transaction(function () use ($team, $user, $kind): void {
            Team::whereKey($team->id)->lockForUpdate()->first();
            $has = BusinessKinds::of($team);

            if (! isset($has[$kind]) && count($has) >= self::MOST) {
                throw ValidationException::withMessages(['kind' => 'Choose at most three. Remove one first.']);
            }

            self::firstOrCreate(['team_id' => $team->id, 'kind' => $kind], ['main' => $has === [], 'chosen_by' => $user->id]);
            self::where('team_id', $team->id)->whereNull('kind')->delete();

            // The industry decides what the rest of InfoDot suggests. One the business gave itself is never changed.
            $industry = BusinessKinds::find($kind)['industry'] ?? null;
            if ($industry !== null && in_array($team->industry, [null, '', Industry::FALLBACK], true)) {
                $team->forceFill(['industry' => $industry])->save();
            }
        });
    }

    /** Keeps what somebody typed whose kind is not in the list. */
    public static function keepWords(Team $team, User $user, string $words): void
    {
        self::updateOrCreate(['team_id' => $team->id, 'kind' => null], ['words' => trim($words), 'chosen_by' => $user->id]);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
