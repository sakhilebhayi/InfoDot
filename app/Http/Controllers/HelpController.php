<?php

namespace App\Http\Controllers;

use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The help centre: step-by-step answers to the problems people write to us about, readable without an account. The words live in
 * database/data/help_articles.php; a search matches titles, summaries, steps and search words.
 */
class HelpController extends Controller
{
    /** @return array{categories: array<string, string>, articles: array<string, array<string, mixed>>} */
    private function data(): array
    {
        return (array) require base_path('database/data/help_articles.php');
    }

    public function index(Request $request): View
    {
        $data = $this->data();
        $q = trim(Str::limit(Input::text($request->query('q', '')), 200, ''));
        $articles = collect($data['articles']);

        if ($q !== '') {
            $terms = collect(preg_split('/\s+/', Str::lower($q)))->filter(fn ($t) => mb_strlen($t) >= 2)->values();
            $articles = $articles->filter(function (array $a) use ($terms) {
                $hay = Str::lower($a['title'].' '.$a['summary'].' '.implode(' ', $a['steps']).' '.($a['words'] ?? ''));

                return $terms->isNotEmpty() && $terms->every(fn ($t) => str_contains($hay, $t));
            });
        }

        return view('help.index', [
            'q' => $q,
            'categories' => $data['categories'],
            'grouped' => $articles->groupBy('category', true),
            'found' => $articles->count(),
        ]);
    }

    public function show(string $article): View
    {
        $data = $this->data();
        abort_unless(isset($data['articles'][$article]), 404);
        $a = $data['articles'][$article];

        $links = collect($a['links'] ?? [])->map(fn (array $l) => [
            'label' => $l[0],
            'href' => Route::has($l[1]) ? route($l[1]) : url($l[1]),
        ])->all();

        return view('help.show', [
            'slug' => $article,
            'a' => $a,
            'category' => $data['categories'][$a['category']] ?? '',
            'links' => $links,
            'related' => collect($data['articles'])->except($article)->where('category', $a['category'])->take(3),
        ]);
    }
}
