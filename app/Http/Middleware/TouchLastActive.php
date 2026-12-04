<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Notes when a signed-in person last used InfoDot, at most once an hour, so "gone quiet" emails are based on a fact. */
class TouchLastActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $user = $request->user();

            if ($user !== null && ($user->last_active_at === null || $user->last_active_at->lt(now()->subHour()))) {
                $user->forceFill(['last_active_at' => now()])->saveQuietly();
            }
        } catch (\Throwable) {
            // noting activity must never fail a page
        }

        return $response;
    }
}
