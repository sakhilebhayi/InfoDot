<?php

use App\Support\OwnerCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner of Pure Systems Group, 2026-12-11: the owner code "PUSY" is not acceptable. Every business whose code is on the blocked list gets a
 * new one from its name (PURE for Pure Systems Group), and the booking references already stored with the old code are rewritten to match.
 * Question, solution and file references are built from the code when shown, so they follow on their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        $teams = DB::table('teams')->whereIn('code', OwnerCode::BLOCKED)->get(['id', 'name', 'code']);

        foreach ($teams as $team) {
            $new = OwnerCode::for((string) $team->name, fn (string $code): bool => DB::table('teams')->where('code', $code)->exists());
            DB::table('teams')->where('id', $team->id)->update(['code' => $new]);

            DB::table('bookings')->where('team_id', $team->id)->where('reference', 'like', $team->code.'-%')->orderBy('id')
                ->each(function ($booking) use ($team, $new): void {
                    DB::table('bookings')->where('id', $booking->id)->update(['reference' => $new.substr((string) $booking->reference, strlen((string) $team->code))]);
                });
        }
    }

    public function down(): void
    {
        // Not reversed: the old code was the problem.
    }
};
