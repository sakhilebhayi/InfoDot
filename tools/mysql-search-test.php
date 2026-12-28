<?php

/*
 * The live search on a real MariaDB. Live, both search boxes ask the database's word index (MATCH ... AGAINST); the PHPUnit suite cannot, because
 * the index does not hold rows a test has not committed, so there it is a plain text match. This commits a few rows and asks the real thing.
 *
 * Run by the CI job "migrations on MySQL" after `php artisan migrate:fresh` (DB_* in the environment). It needs a throwaway database.
 *
 *   php tools/mysql-search-test.php
 */

use App\Livewire\Search;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';

// As a web request: a command has nobody behind it, so there the rule about who may see what is left out on purpose (HasKnowledgeVisibility).
putenv('APP_RUNNING_IN_CONSOLE=false');

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['search.fulltext' => true, 'scout.driver' => 'null', 'cache.default' => 'array']);

if (DB::connection()->getDriverName() !== 'mysql') {
    fwrite(STDERR, 'This test needs MariaDB (DB_CONNECTION=mysql); got '.DB::connection()->getDriverName().".\n");
    exit(2);
}

$failed = 0;
$check = function (bool $ok, string $what) use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'ok   ' : 'FAIL ').$what."\n";
};

$mine = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
$theirs = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
$question = fn (User $by, string $text, string $seen) => Questions::withoutEvents(fn () => Questions::forceCreate([
    'user_id' => $by->id, 'team_id' => $by->currentTeam->id, 'question' => $text, 'description' => 'Described.', 'status' => 0, 'visibility' => $seen,
]));
$question($theirs, 'Zebra crossing repairs shared', 'public');
$question($theirs, 'Zebra crossing repairs private', 'company');
$question($mine, 'Zebra crossing repairs mine', 'company');
Solutions::withoutEvents(fn () => Solutions::forceCreate([
    'user_id' => $mine->id, 'team_id' => $mine->currentTeam->id, 'solution_title' => 'Painting a zebra crossing', 'solution_description' => 'Paint it.',
    'tags' => 'roads', 'duration' => 1, 'duration_type' => 'days', 'steps' => 1, 'visibility' => 'company',
]));

// The box in the header: starts of words, whole words in any order, and nobody else's company.
Auth::login($mine);
$typed = function (string $text): array {
    $box = new Search;
    $box->query = $text;

    return [$box->questions()->pluck('question')->sort()->values()->all(), $box->solutions()->pluck('solution_title')->all()];
};
$both = [['Zebra crossing repairs mine', 'Zebra crossing repairs shared'], ['Painting a zebra crossing']];
$queries = [];
DB::listen(function ($q) use (&$queries) {
    $queries[] = strtolower($q->sql);
});
$check($typed('zebra') === $both, 'header: a word finds my own and the shared question, and my solution, not another company\'s');
$check(collect($queries)->contains(fn (string $sql) => str_contains($sql, 'in boolean mode')), 'header: the word index was asked');
$check(! collect($queries)->contains(fn (string $sql) => str_contains($sql, ' like ')), 'header: the index search did not fail and fall back');
$check($typed('zeb') === $both, 'header: the start of a word is enough');
$check($typed('crossing zebra') === $both, 'header: words in any order');
$check($typed('zebra -crossing* "') === $both, 'header: signs the index gives a meaning to are ignored');
$check($typed('quagga') === [[], []], 'header: a word nobody wrote finds nothing');
Auth::logout();

// The results page, signed out: shared questions only.
$page = $app->make(HttpKernel::class)->handle(Request::create('/solution-results?search=zebra'));
$html = Str::after((string) $page->getContent(), '<main');
$check($page->getStatusCode() === 200, 'results page: opens (got '.$page->getStatusCode().')');
$check(str_contains($html, 'repairs shared'), 'results page: a visitor finds the shared question');
$check(! str_contains($html, 'repairs private') && ! str_contains($html, 'repairs mine') && ! str_contains($html, 'Painting a zebra'), 'results page: a visitor finds nothing a company keeps to itself');

exit($failed === 0 ? 0 : 1);
