<?php

namespace App\Http\Controllers;

use App\Models\PlatformCatalogue;
use App\Support\BusinessTools;
use App\Support\Platforms;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What InfoDot itself knows about each platform right now: the state set in the platform catalogue. No outside checks, no promises beyond that. */
class PlatformStatusController extends Controller
{
    public function __invoke(Request $request): View
    {
        $rows = PlatformCatalogue::query()->whereIn('key', array_keys(Platforms::visible()))->get()->keyBy('key');
        $list = [];

        foreach (array_keys(Platforms::visible()) as $key) {
            if ($key !== 'infodot' && ! BusinessTools::shown((string) $key)) {
                continue;
            }
            $entry = $rows->get($key);
            $state = $key === 'infodot' ? PlatformCatalogue::OPERATIONAL : ($entry->operational_status ?? PlatformCatalogue::OPERATIONAL);
            $list[] = [
                'name' => $key === 'infodot' ? 'InfoDot' : (string) (BusinessTools::catalogue()[$key]['name'] ?? $entry->name ?? $key),
                'state' => $state,
                'label' => match ($state) {
                    PlatformCatalogue::OPERATIONAL => 'Working',
                    PlatformCatalogue::DEGRADED => 'Working, with a known fault',
                    PlatformCatalogue::MAINTENANCE => 'Under maintenance',
                    PlatformCatalogue::UNAVAILABLE => 'Temporarily unavailable',
                    default => 'Not open yet',
                },
                'message' => $entry?->unavailableMessage(),
            ];
        }

        return view('status', ['platforms' => $list, 'checkedAt' => now()->timezone(config('app.display_timezone'))->format('j F Y, H:i')]);
    }
}
