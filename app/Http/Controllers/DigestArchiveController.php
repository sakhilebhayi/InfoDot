<?php

namespace App\Http\Controllers;

use App\Models\DigestEdition;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The public side of the Business Growth Digest (owner brief 2026-12-15): every published edition, each on its own page, and Atom feeds
 * of them, all and per theme. Only published editions appear: approved, and past their send time.
 */
class DigestArchiveController extends Controller
{
    public function index(): View
    {
        return view('digest.index', [
            'editions' => DigestEdition::published()->orderByDesc('send_at')->paginate(20),
            'themes' => (array) config('digest.themes'),
        ]);
    }

    public function show(DigestEdition $edition): View
    {
        abort_unless($edition->isPublished(), 404);

        return view('digest.show', ['edition' => $edition->load('sections'), 'preview' => false]);
    }

    public function feed(?string $theme = null): Response
    {
        abort_if($theme !== null && ! array_key_exists($theme, (array) config('digest.themes')), 404);

        $editions = DigestEdition::published()->with('sections')
            ->when($theme !== null, fn ($q) => $q->where('theme', $theme))
            ->orderByDesc('send_at')->limit(30)->get();

        return response()->view('digest.feed', [
            'editions' => $editions,
            'title' => 'InfoDot Business Growth Digest'.($theme !== null ? ': '.config('digest.themes.'.$theme.'.name') : ''),
            'self' => $theme !== null ? route('digest.feed.theme', $theme) : route('digest.feed'),
        ])->header('Content-Type', 'application/atom+xml; charset=UTF-8');
    }
}
