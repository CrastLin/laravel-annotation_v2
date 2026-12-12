<?php

declare(strict_types=1);

/**
 * Bootstrap for the annotation integration tests.
 *
 * Usage:
 *   php tests/annotation_http_suite.php http://127.0.0.1:8091 fpm
 *   php tests/annotation_lock_race.php http://127.0.0.1:8001 octane
 *
 * The scripts are plain CLI programs: they talk to a running HTTP server and
 * do not require Composer autoloading or a Laravel bootstrap.
 */

require_once __DIR__ . '/Support/HttpClient.php';

use Crastlin\LaravelAnnotation\Tests\Support\HttpClient;

if (!extension_loaded('curl')) {
    fwrite(STDERR, "ext-curl is required for the annotation test suite.\n");
    exit(2);
}

/**
 * Resolve BASE and MODE from CLI arguments.
 *
 * @param list<string> $argv
 *
 * @return array{base:string, mode:string, client:HttpClient}
 */
function annotation_test_context(array $argv): array
{
    $base = $argv[1] ?? 'http://127.0.0.1:8091';
    $mode = $argv[2] ?? 'fpm';
    $base = rtrim($base, '/');

    return ['base' => $base, 'mode' => $mode, 'client' => new HttpClient($base)];
}

/**
 * Emit a JSON payload compatible with the original Python scripts.
 */
function annotation_test_output(array $payload): void
{
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
}
