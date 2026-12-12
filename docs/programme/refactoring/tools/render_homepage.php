<?php

/*
 * Renders the homepage (GET /) for a visitor and for a signed-in person on a throwaway in-memory database, and prints
 * the HTML with the parts that change on every request blanked (the CSRF token, the script nonce, Livewire's snapshot
 * and id). Used to show a refactor of the homepage view changes nothing: run it before and after and compare.
 * Touches no real database: the connection is SQLite in memory, migrated for the run.
 *
 * Build the assets first (npx vite build), so every image the page names is in the manifest; put public/build back after.
 *
 * Usage: php docs/programme/refactoring/tools/render_homepage.php <app root>
 */

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$root = $argv[1] ?? getcwd();
foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'BROADCAST_CONNECTION' => 'null', 'SCOUT_DRIVER' => 'null'] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    fwrite(STDERR, "refusing to run: not on an in-memory database\n");
    exit(1);
}
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);

$clean = static fn (string $html): string => preg_replace([
    '/(name="_token" value=")[^"]*/',
    '/(name="csrf-token" content=")[^"]*/',
    '/(nonce=")[^"]*/',
    '/(wire:snapshot=")[^"]*/',
    '/(wire:id=")[^"]*/',
    '/("csrf":")[^"]*/',
    '/(data-csrf=")[^"]*/',
], '$1-', $html);

$render = static function (?User $user) use ($app, $clean): string {
    auth()->forgetGuards();
    if ($user !== null) {
        auth()->guard('web')->setUser($user);
    }
    $response = $app->make(Kernel::class)->handle(Request::create('/', 'GET'));
    if (isset($response->exception)) {
        fwrite(STDERR, get_class($response->exception).": ".$response->exception->getMessage()."\n");
    }

    return $response->getStatusCode()."\n".$clean((string) $response->getContent());
};

echo "== visitor\n", $render(null), "\n";
$person = User::factory()->create(['name' => 'Thandi Mokoena', 'email_verified_at' => now()]);
echo "== signed in\n", $render($person), "\n";
