<?php

namespace App\Http\Controllers;

use App\Models\TeamProfile;
use App\Support\Capture\SocialProfile;
use App\Support\Capture\WebAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What a website or social profile field will be saved as, asked by the page when the person leaves the field.
 * It runs the same reader the save runs, so the page never carries a second copy of the rules. Nothing is stored.
 */
class CapturePreviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $kinds = ['web', ...array_map(fn (string $platform) => "social:$platform", TeamProfile::LINK_KEYS)];
        $data = $request->validate([
            'kind' => ['required', Rule::in($kinds)],
            'value' => ['nullable', 'string', 'max:500'],
        ]);

        $kind = $data['kind'];
        $result = $kind === 'web'
            ? WebAddress::resolve($data['value'] ?? '')
            : SocialProfile::resolve(substr($kind, 7), $data['value'] ?? '');

        return response()->json([
            'ok' => $result->ok(),
            'empty' => $result->isEmpty(),
            'shown' => $result->shown,
            'message' => $result->message,
        ]);
    }
}
