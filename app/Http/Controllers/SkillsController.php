<?php

namespace App\Http\Controllers;

use App\Services\Earn\EarnFeatures;
use App\Services\Skills\SkillFinder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * "What do you know how to do?" (owner brief 2026-12-26, skills to business). Someone types what they can do, a tool they use or a problem
 * they solve, and sees the businesses it can become. Open to everyone and works without scripts. What is typed is not kept.
 */
class SkillsController extends Controller
{
    public function __invoke(Request $request, SkillFinder $finder, EarnFeatures $earn): View
    {
        $typed = $request->query('q');
        $words = is_string($typed) ? Str::limit(trim(mb_scrub($typed)), 120, '') : '';
        $open = $finder->open();

        return view('skills', [
            'words' => $words,
            'found' => $words === '' ? collect() : $finder->find($words, $open),
            'questions' => $words === '' ? collect() : $finder->questions($words),
            'industries' => $open->groupBy('industry')->sortKeys(),
            'total' => $open->count(),
            'ideaFinder' => $earn->available(EarnFeatures::IDEA_FINDER),
        ]);
    }
}
