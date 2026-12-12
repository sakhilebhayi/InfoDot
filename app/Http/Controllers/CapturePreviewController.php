<?php

namespace App\Http\Controllers;

use App\Models\TeamProfile;
use App\Support\Capture\Capture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a website, social profile, phone, official number or amount field will be saved as, asked by the page when the person leaves the field.
 * It runs the same reader the save runs, so the page never carries a second copy of the rules. Nothing is stored.
 */
class CapturePreviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $kinds = ['web', 'phone', 'money', 'registration', 'vat', ...array_map(fn (string $platform) => "social:$platform", TeamProfile::LINK_KEYS)];
        $data = $request->validate([
            // `phone:ZA` names the country a number without a country code is read in; `vat:ZA` the country whose shape applies.
            'kind' => ['required', 'string', fn (string $attribute, mixed $value, \Closure $fail) => in_array($value, $kinds, true) || preg_match('/^(phone|registration|vat|province|postcode):[A-Z]{2}$/', (string) $value) === 1 ? null : $fail('That kind of field is not known.')],
            'value' => ['nullable', 'string', 'max:500'],
        ]);

        $result = Capture::resolve($data['kind'], $data['value'] ?? '');

        return response()->json([
            'ok' => $result->ok(),
            'empty' => $result->isEmpty(),
            'shown' => $result->shown,
            'message' => $result->message,
        ]);
    }
}
