<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * What one company's platforms share with each other (R-81 Phase 3): per company and pair of platforms, when the pair
 * last worked for the company and whether the company has stopped it. Read by the Connected platforms page and by
 * the token endpoint, which issues nothing for a pair a company has stopped.
 */
class ConnectCompanyLink extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'stopped_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function stopper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public static function isStopped(Team $team, string $caller, string $receiver): bool
    {
        return self::where('team_id', $team->id)->where('caller', $caller)->where('receiver', $receiver)->whereNotNull('stopped_at')->exists();
    }

    /** Noting that a pair worked must never be the reason a token is not issued: a failure here is reported and swallowed. */
    public static function used(Team $team, string $caller, string $receiver): void
    {
        rescue(function () use ($team, $caller, $receiver) {
            $key = ['team_id' => $team->id, 'caller' => mb_substr($caller, 0, 40), 'receiver' => mb_substr($receiver, 0, 40)];

            DB::table('connect_company_links')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
            DB::table('connect_company_links')->where($key)->update(['last_used_at' => now(), 'updated_at' => now()]);
        });
    }

    public static function stop(Team $team, string $caller, string $receiver, User $by): void
    {
        self::updateOrCreate(
            ['team_id' => $team->id, 'caller' => $caller, 'receiver' => $receiver],
            ['stopped_at' => now(), 'stopped_by' => $by->id],
        );
    }

    public static function resume(Team $team, string $caller, string $receiver): void
    {
        self::where('team_id', $team->id)->where('caller', $caller)->where('receiver', $receiver)->update(['stopped_at' => null, 'stopped_by' => null]);
    }
}
