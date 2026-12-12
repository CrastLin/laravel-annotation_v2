<?php

declare(strict_types=1);

/**
 * Octane / FPM request-isolation stress checks (PHP edition).
 *
 * Usage:
 *   php tests/annotation_state_stress.php http://127.0.0.1:8091 fpm
 *   php tests/annotation_state_stress.php http://127.0.0.1:8001 octane
 *
 * PHP port of tests/annotation_state_stress.py. Verifies that per-request state
 * (SingletonTrait hits, injected tokens, Context, Redis client identity) is not
 * leaked across concurrent requests.
 */

require_once __DIR__ . '/bootstrap.php';

use Crastlin\LaravelAnnotation\Tests\Support\HttpClient;

$context = annotation_test_context($argv);
/** @var HttpClient $client */
$client = $context['client'];
$MODE = $context['mode'];
$BASE = $context['base'];

// 20 sequential requests: SingletonTrait hits must be 1 each, instance unique each.
$singletonHits = [];
$singletonInstances = [];
for ($i = 0; $i < 20; $i++) {
    $r = $client->request('GET', '/inject/singleton');
    if (is_array($r['body'])) {
        if (array_key_exists('hits', $r['body'])) {
            $singletonHits[] = $r['body']['hits'];
        }
        if (array_key_exists('instance', $r['body'])) {
            $singletonInstances[] = $r['body']['instance'];
        }
    }
}
$singletonHits = array_values(array_unique($singletonHits));
sort($singletonHits);
$singletonInstances = count(array_unique($singletonInstances));

// 20 concurrent inject calls with distinct tokens; no cross-talk allowed.
$injectSpecs = [];
for ($i = 0; $i < 20; $i++) {
    $token = sprintf('tok-%d', $i);
    $injectSpecs[] = [
        'method' => 'GET',
        'path' => sprintf('/inject/param-inject?params[v]=%d', $i),
        'data' => null,
        'headers' => ['token' => $token],
    ];
}
$injects = $client->multi($injectSpecs, 10);

$injectionCrossTalk = [];
foreach ($injects as $i => $r) {
    $token = sprintf('tok-%d', $i);
    $got = is_array($r['body']) ? ($r['body']['token'] ?? null) : $r['body'];
    if ($got !== $token) {
        $injectionCrossTalk[] = ['i' => $i, 'token' => $token, 'got' => $got];
    }
}

// 20 concurrent context calls; `before` must always be null.
$contextSpecs = [];
for ($i = 0; $i < 20; $i++) {
    $contextSpecs[] = [
        'method' => 'POST',
        'path' => '/inject/context',
        'data' => ['value' => sprintf('v%d', $i)],
    ];
}
$contexts = $client->multi($contextSpecs, 10);

$contextBeforeNonNull = [];
foreach ($contexts as $r) {
    if (is_array($r['body']) && ($r['body']['before'] ?? null) !== null) {
        $contextBeforeNonNull[] = $r['body']['before'];
    }
}

// 5 sequential Redis client checks; observe object identity (reuse vs per-request).
$redisObjectIds = [];
for ($i = 0; $i < 5; $i++) {
    $r = $client->request('GET', '/inject/redis');
    if (is_array($r['body']) && array_key_exists('object', $r['body'])) {
        $redisObjectIds[] = $r['body']['object'];
    }
}

$ok = $singletonHits === [1]
    && $singletonInstances === 20
    && empty($injectionCrossTalk)
    && empty($contextBeforeNonNull);

annotation_test_output([
    'mode' => $MODE,
    'base' => $BASE,
    'singleton_hits' => $singletonHits,
    'singleton_instances' => $singletonInstances,
    'injection_cross_talk' => $injectionCrossTalk,
    'context_before_non_null' => $contextBeforeNonNull,
    'redis_object_ids' => $redisObjectIds,
    'result' => $ok ? 'PASS' : 'FAIL',
]);
