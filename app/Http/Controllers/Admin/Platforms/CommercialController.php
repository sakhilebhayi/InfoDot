<?php

namespace App\Http\Controllers\Admin\Platforms;

use App\Http\Controllers\Admin\Platforms\Concerns\ActsAsAdministrator;
use App\Http\Controllers\Controller;
use App\Models\PlatformCatalogueEvent;
use App\Services\Commercial\CommercialMode;
use App\Services\Commercial\CommercialRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Whether InfoDot takes money (commercial readiness brief, section 7), for platform administrators (route middleware). Moving
 * between modes needs the target's name typed and a reason, and is kept in the audit trail. Nothing on this page charges anyone.
 */
class CommercialController extends Controller
{
    use ActsAsAdministrator;

    public function show(CommercialMode $mode): View
    {
        return view('admin.platforms.commercial', [
            'chosen' => $mode->chosen(),
            'current' => $mode->current(),
            'forcedOff' => $mode->forcedOff(),
            'next' => $mode->allowedNext(),
            'history' => PlatformCatalogueEvent::with('actor')->where('subject_type', CommercialMode::SUBJECT)->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, CommercialMode $mode): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(CommercialMode::MODES)],
            'confirmation' => ['required', 'string', 'max:40'],
            'reason' => self::REASON,
        ], self::REASON_MESSAGES + ['confirmation.required' => 'Type the name of the mode to confirm.']);

        $back = redirect()->route('admin.platforms.commercial');

        try {
            $to = $mode->change($request->user(), $data['mode'], $data['confirmation'], $data['reason']);
        } catch (CommercialRefused $e) {
            return $back->withInput()->withErrors(['refused' => $e->getMessage()]);
        }

        return $back->with('status', 'InfoDot is now in '.CommercialMode::label($to).'.'.($mode->forcedOff() ? ' The emergency stop on the server still holds it in preparation mode.' : ''));
    }
}
