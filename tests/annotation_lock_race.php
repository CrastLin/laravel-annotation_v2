<?php

declare(strict_types=1);

/**
 * SyncLock expiry race: ensure an expired lock owner cannot delete a newer lock.
 *
 * Usage:
 *   php tests/annotation_lock_race.php http://127.0.0.1:8091 fpm
 *   php tests/annotation_lock_race.php http://127.0.0.1:8001 octane
 *
 * PHP port of tests/annotation_lock_race.py. Three staggered requests are sent:
 * A at 0s, B at 1.2s, C at 2.05s. If A (the stale owner) could delete B's newer
 * lock, C would succeed; a correct compare-and-delete makes C return 503.
 */

require_once __DIR__ . '/bootstrap.php';

$context = annotation_test_context($argv);
/** @var \Crastlin\LaravelAnnotation\Tests\Support\HttpClient $client */
$client = $context['client'];
$MODE = $context['mode'];

$out = $client->staggered([
    ['method' => 'POST', 'path' => '/intercept/lock-race', 'data' => [], 'delay' => 0.0],
    ['method' => 'POST', 'path' => '/intercept/lock-race', 'data' => [], 'delay' => 1.2],
    ['method' => 'POST', 'path' => '/intercept/lock-race', 'data' => [], 'delay' => 2.05],
]);

$results = ['A' => $out[0]['body'], 'B' => $out[1]['body'], 'C' => $out[2]['body']];

/** @param mixed $body */
function race_ok($body): bool
{
    return is_array($body) && ($body['ok'] ?? null) === true;
}

$aOk = race_ok($results['A']);
$bOk = race_ok($results['B']);
$cOk = race_ok($results['C']);

annotation_test_output([
    'mode' => $MODE,
    'results' => $results,
    'A_ok' => $aOk,
    'B_ok' => $bOk,
    'C_ok_while_B_holds_lock' => $cOk,
    'verdict' => ($aOk && $bOk && $cOk) ? 'FAIL (stale owner deleted newer lock)' : 'PASS',
]);
