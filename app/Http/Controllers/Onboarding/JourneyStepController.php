<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Services\Journey\Journey;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** R-78 phase 5: a person may set a journey step aside, and bring it back. Setting aside never marks anything done. */
class JourneyStepController extends Controller
{
    public function skip(Request $request, string $stage): RedirectResponse
    {
        abort_unless(in_array($stage, Journey::SKIPPABLE, true), 404);

        DB::table('journey_skips')->updateOrInsert(['user_id' => $request->user()->id, 'stage' => $stage], ['updated_at' => now(), 'created_at' => now()]);
        Toast::flash('Set aside. It will wait here until you want it.');

        return redirect()->route('dashboard');
    }

    public function restore(Request $request, string $stage): RedirectResponse
    {
        abort_unless(in_array($stage, Journey::SKIPPABLE, true), 404);

        DB::table('journey_skips')->where(['user_id' => $request->user()->id, 'stage' => $stage])->delete();
        Toast::flash('Brought back.');

        return redirect()->route('dashboard');
    }
}
