<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\PlatformAccess;
use App\Support\Input;
use App\Support\PlatformSecret;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/connect/v1/people/{uuid}/companies/{company}/logo (actionable workflows W3): the company's current logo, for a
 * platform that offers to put it in the company's own brand kit there. The person context names whether a logo exists
 * (`profile.logo`); this hands over the picture itself, because the file sits on InfoDot's private disk.
 *
 * The same proof and the same least-privilege rule as the context read: the calling platform's own secret, and only a
 * company this person may use the calling platform for. Anything else is 404, so a secret cannot confirm what another
 * company holds. The stored file is the re-encoded derivative TeamMediaService keeps (never a raw upload), and only an
 * image of the kinds a brand kit takes is ever handed over.
 */
class CompanyLogoController extends Controller
{
    /** What a platform's brand kit accepts, as it accepts an upload. */
    public const MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    public const MAX_BYTES = 1024 * 1024;

    public function __invoke(Request $request, string $uuid, string $company, PlatformAccess $access): Response
    {
        abort_unless((bool) config('connect.enabled'), 404);

        $caller = Input::text($request->header('X-Dot-Platform'));

        if ($caller === '' || strlen($caller) > 40 || ! PlatformSecret::proves($request, $caller)) {
            return $this->refuse($caller, 'service secret missing or wrong', 401);
        }

        if (! PlatformSecret::live($caller)) {
            return $this->refuse($caller, 'platform not registered or not live', 403);
        }

        $person = Str::isUuid($uuid) ? User::where('uuid', $uuid)->first() : null;
        $team = Str::isUuid($company) ? Team::where('uuid', $company)->first() : null;

        if ($person === null || $team === null || $person->isSuspended() || $person->email_verified_at === null
            || ! $person->belongsToTeam($team) || ! $access->decideFor($person, $team, $caller)->allowed) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $logo = $team->logo;

        if (! $logo instanceof Attachment || ! in_array($logo->mime, self::MIMES, true)
            || ! Storage::disk(Attachment::DISK)->exists($logo->path) || Storage::disk(Attachment::DISK)->size($logo->path) > self::MAX_BYTES) {
            return response()->json(['error' => 'not_found'], 404);
        }

        return response((string) Storage::disk(Attachment::DISK)->get($logo->path), 200, [
            'Content-Type' => $logo->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="logo"',
        ]);
    }

    private function refuse(string $platform, string $reason, int $status): Response
    {
        Log::warning('Connect logo read refused.', ['platform' => mb_substr($platform, 0, 40), 'reason' => $reason]);

        return response()->json(['error' => 'invalid_request'], $status);
    }
}
