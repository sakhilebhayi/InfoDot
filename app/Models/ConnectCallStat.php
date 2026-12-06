<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Counts of the Connect tokens InfoDot issued and refused, per calling platform, receiving platform, kind and day
 * (R-81). Read by the Connections view. Holds no person, company or token.
 */
class ConnectCallStat extends Model
{
    public const SERVICE = 'service';

    public const ON_BEHALF = 'on_behalf';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['day' => 'date', 'last_issued_at' => 'datetime', 'last_refused_at' => 'datetime', 'issued' => 'integer', 'refused' => 'integer'];
    }

    public static function issued(string $caller, string $receiver, string $kind): void
    {
        self::bump($caller, $receiver, $kind, 'issued', ['last_issued_at' => now()]);
    }

    public static function refused(string $caller, string $receiver, string $kind, string $reason): void
    {
        self::bump($caller, $receiver, $kind, 'refused', ['last_refused_at' => now(), 'last_refusal' => mb_substr($reason, 0, 60)]);
    }

    /**
     * Counting must never be the reason a token is not issued: a failure here is reported and swallowed.
     *
     * @param  array<string, mixed>  $stamp
     */
    private static function bump(string $caller, string $receiver, string $kind, string $column, array $stamp): void
    {
        rescue(function () use ($caller, $receiver, $kind, $column, $stamp) {
            $key = ['caller' => mb_substr($caller, 0, 40), 'receiver' => mb_substr($receiver, 0, 40), 'kind' => $kind, 'day' => now()->toDateString()];

            DB::table('connect_call_stats')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
            DB::table('connect_call_stats')->where($key)->update([$column => DB::raw($column.' + 1'), 'updated_at' => now()] + $stamp);
        });
    }
}
