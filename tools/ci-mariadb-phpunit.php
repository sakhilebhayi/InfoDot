<?php

/**
 * Writes phpunit.mariadb.xml: phpunit.xml with the database changed to MariaDB, and one part of the test files. Run by ci.yml.
 * Usage: php tools/ci-mariadb-phpunit.php <part> <parts>. phpunit.xml sets the database itself, so the environment cannot.
 */
[$part, $parts] = [(int) ($argv[1] ?? 0), (int) ($argv[2] ?? 0)];
if ($part < 1 || $part > $parts) {
    fwrite(STDERR, "Usage: ci-mariadb-phpunit.php <part> <parts>\n");
    exit(1);
}

chdir(dirname(__DIR__));
$xml = new DOMDocument;
$xml->load('phpunit.xml');
$xpath = new DOMXPath($xml);

$files = [];
foreach ($xpath->query('//testsuite/directory') as $directory) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory->textContent, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), 'Test.php')) {
            $files[] = $file->getPathname();
        }
    }
}
$files = array_values(array_unique($files));
sort($files);
$mine = array_values(array_filter($files, fn (int $i): bool => $i % $parts === $part - 1, ARRAY_FILTER_USE_KEY));

$suites = $xpath->query('//testsuites')->item(0);
while ($suites->firstChild) {
    $suites->removeChild($suites->firstChild);
}
$suite = $suites->appendChild($xml->createElement('testsuite'));
$suite->setAttribute('name', 'MariaDB');
foreach ($mine as $file) {
    $suite->appendChild($xml->createElement('file', $file));
}

$php = $xpath->query('//php')->item(0);
foreach (['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'testing', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_USERNAME' => 'root', 'DB_PASSWORD' => 'root', 'SEARCH_FULLTEXT' => 'false'] as $name => $value) {
    $setting = $xpath->query("//php/server[@name='$name']")->item(0) ?? $php->appendChild($xml->createElement('server'));
    $setting->setAttribute('name', $name);
    $setting->setAttribute('value', $value);
}
$xml->save('phpunit.mariadb.xml');
printf("Part %d of %d: %d of %d test files\n", $part, $parts, count($mine), count($files));
