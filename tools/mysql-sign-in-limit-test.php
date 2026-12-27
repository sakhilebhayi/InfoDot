<?php

/*
 * The sign-in limit on a real MySQL. The live database matches an email address while ignoring capitals, accents and some invisible
 * characters; SQLite, which the PHPUnit suite uses, does not. This checks with the real collation that every spelling MySQL takes for one
 * account is counted as that account (App\Support\AccountLimitKey, Fortify advisory GHSA-j2hx-42rj-gx4f).
 *
 * Run by the CI job "migrations on MySQL" after `php artisan migrate:fresh` (DB_* in the environment). It needs a throwaway database: it
 * creates a user. Exit code 0 only if every spelling was counted as the same account and none is a different one.
 *
 *   php tools/mysql-sign-in-limit-test.php
 */

use App\Models\User;
use App\Support\AccountLimitKey;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDriverName() !== 'mysql') {
    fwrite(STDERR, 'This test needs MySQL (DB_CONNECTION=mysql); got '.DB::connection()->getDriverName().".\n");
    exit(2);
}

$user = User::factory()->create(['email' => 'thandi.limit@example.org']);
$spellings = [
    'as stored' => 'thandi.limit@example.org',
    'capitals' => 'Thandi.LIMIT@example.org',
    'zero-width space' => "tha\u{200B}ndi.limit@example.org",
    'two zero-width spaces' => "tha\u{200B}\u{200B}ndi.limit@example.org",
    'zero-width joiner' => "thandi\u{200D}.limit@example.org",
    'soft hyphen' => "thandi.li\u{00AD}mit@example.org",
    'an accent' => 'thándi.limit@example.org',
    'full-width letter' => "th\u{FF41}ndi.limit@example.org",
];

$failed = 0;
$ignored = 0;
foreach ($spellings as $name => $email) {
    $matches = User::query()->where('email', $email)->exists();
    $counted = AccountLimitKey::for($email) === 'user:'.$user->id;
    $ignored += $matches && $email !== 'thandi.limit@example.org' ? 1 : 0;
    $failed += $matches === $counted ? 0 : 1;
    printf("%-4s %-22s MySQL %s, counted as %s\n", $matches === $counted ? 'ok' : 'FAIL', $name, $matches ? 'takes it for the account' : 'does not match it', $counted ? 'the account' : 'another');
}

if (AccountLimitKey::for('someone.else@example.org') === 'user:'.$user->id) {
    echo "FAIL a different address is counted as this account\n";
    $failed++;
}
if ($ignored < 2) {
    echo "FAIL MySQL matched fewer than two other spellings, so this run proves nothing: check the collation\n";
    $failed++;
}

$user->forceDelete();
exit($failed === 0 ? 0 : 1);
