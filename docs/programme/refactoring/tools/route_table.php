<?php

use Illuminate\Contracts\Console\Kernel;

/*
 * Prints every registered route in registration order (the order that decides which route answers a request): methods,
 * URI, name, action, middleware, parameter patterns and defaults. Used to show a routes refactor changes nothing:
 * run it before and after and compare the two outputs.
 *
 * Usage: php docs/programme/refactoring/tools/route_table.php <app root>
 */

$root = $argv[1] ?? getcwd();
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach (app('router')->getRoutes()->getRoutes() as $route) {
    $action = $route->getAction();
    $uses = $action['uses'] ?? null;
    if ($uses instanceof Closure) {
        $ref = new ReflectionFunction($uses);
        // A closure is named by its own code (each line trimmed), so moving it to another file or indent keeps its name.
        $lines = array_slice(file($ref->getFileName()), $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1);
        $uses = 'Closure:'.md5(implode("\n", array_map('trim', $lines)));
    }
    echo json_encode([
        implode('|', $route->methods()),
        $route->uri(),
        $route->getName(),
        $uses,
        $route->gatherMiddleware(),
        $route->wheres,
        $route->defaults,
        $route->getDomain(),
    ], JSON_UNESCAPED_SLASHES), "\n";
}
