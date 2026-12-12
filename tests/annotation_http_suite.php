<?php

declare(strict_types=1);

/**
 * Laravel annotation v2.0.5beta HTTP test suite (PHP edition).
 *
 * Usage:
 *   php tests/annotation_http_suite.php http://127.0.0.1:8091 fpm
 *   php tests/annotation_http_suite.php http://127.0.0.1:8001 octane
 *
 * This is a PHP port of tests/annotation_http_suite.py and produces the same
 * JSON schema, so it can be diffed against the Python result files.
 */

require_once __DIR__ . '/bootstrap.php';

use Crastlin\LaravelAnnotation\Tests\Support\HttpClient;

$context = annotation_test_context($argv);
/** @var HttpClient $client */
$client = $context['client'];
$BASE = $context['base'];
$MODE = $context['mode'];

/** @var list<array{id:string, name:string, status:string, expected:mixed, actual:mixed, note:string}> $RESULTS */
$RESULTS = [];

/**
 * @param mixed $expected
 * @param mixed $actual
 */
function record(string $caseId, string $name, bool $ok, $expected, $actual, string $note = ''): void
{
    global $RESULTS;
    $RESULTS[] = [
        'id' => $caseId,
        'name' => $name,
        'status' => $ok ? 'PASS' : 'FAIL',
        'expected' => $expected,
        'actual' => $actual,
        'note' => $note,
    ];
}

/**
 * @param array{status:int, body:mixed, raw:string} $response
 */
function is_ok(array $response): bool
{
    $body = $response['body'];

    return $response['status'] === 200 && is_array($body) && ($body['ok'] ?? null) === true;
}

/**
 * @param array{status:int, body:mixed, raw:string} $response
 */
function is_rejected(array $response): bool
{
    $body = $response['body'];

    return $response['status'] === 200 && is_array($body)
        && isset($body['code']) && is_int($body['code']) && $body['code'] !== 0;
}

/**
 * @param callable(array{status:int, body:mixed, raw:string}):bool $predicate
 * @param array<string,string> $headers
 * @param mixed $data
 * @param mixed $expected
 */
function expect(
    HttpClient $client,
    string $caseId,
    string $name,
    string $method,
    string $path,
    callable $predicate,
    $expected,
    $data = null,
    ?array $headers = null,
    string $note = ''
): void {
    $response = $client->request($method, $path, $data, $headers ?? []);
    try {
        $ok = (bool) $predicate($response);
    } catch (\Throwable $e) {
        $ok = false;
        $note = trim($note . ' assertion-error: ' . $e->getMessage());
    }
    record($caseId, $name, $ok, $expected, [
        'status' => $response['status'],
        'body' => $response['body'],
        'raw' => substr($response['raw'], 0, 160),
    ], $note);
}

/** @return list<array{status:int, body:mixed, raw:string}> */
function concurrent(HttpClient $client, string $path, mixed $form, ?array $headers = null, int $times = 2): array
{
    return $client->concurrent('POST', $path, $form, $headers, $times);
}

/** @param list<array{status:int, body:mixed, raw:string}> $out */
function ok_count(array $out): int
{
    return count(array_filter($out, 'is_ok'));
}

/** @param list<array{status:int, body:mixed, raw:string}> $out */
function rejected_count(array $out): int
{
    return count(array_filter($out, 'is_rejected'));
}

// ---------------------------------------------------------------- routing ---
expect($client, 'TC-R01', 'GET basic/ping', 'GET', '/basic/ping',
    fn($r) => is_ok($r) && ($r['body']['case'] ?? null) === 'ping', '200 ok/case=ping');

expect($client, 'TC-R02', 'POST basic/echo form', 'POST', '/basic/echo',
    fn($r) => is_ok($r) && ($r['body']['method'] ?? null) === 'POST'
        && ($r['body']['input']['k'] ?? null) === 'v', '200 echo POST input', ['k' => 'v']);

$routeCases = [
    ['PUT', '/basic/put', 'put'],
    ['PATCH', '/basic/patch', 'patch'],
    ['DELETE', '/basic/delete', 'delete'],
    ['OPTIONS', '/basic/options', 'options'],
];
$i = 3;
foreach ($routeCases as [$method, $path, $case]) {
    expect($client, sprintf('TC-R%02d', $i++), "{$method} basic/{$case}", $method, $path,
        fn($r) => is_ok($r) && ($r['body']['case'] ?? null) === $case, "200 ok/case={$case}");
}

expect($client, 'TC-R07', 'ANY mapping GET/POST', 'GET', '/basic/any',
    fn($r) => is_ok($r) && ($r['body']['case'] ?? null) === 'any', '200 ok/case=any');
expect($client, 'TC-R08', 'ANY mapping POST', 'POST', '/basic/any',
    fn($r) => is_ok($r) && ($r['body']['method'] ?? null) === 'POST', '200 ok/method=POST');
expect($client, 'TC-R09', 'where numeric accept', 'GET', '/basic/where/123',
    fn($r) => is_ok($r) && (string) ($r['body']['id'] ?? '') === '123', '200 id=123');
expect($client, 'TC-R10', 'where numeric reject', 'GET', '/basic/where/abc',
    fn($r) => $r['status'] === 404, '404');
expect($client, 'TC-R11', 'match multi methods', 'POST', '/basic/multi/9',
    fn($r) => is_ok($r) && (string) ($r['body']['id'] ?? '') === '9', '200 id=9');
expect($client, 'TC-R12', 'named route', 'GET', '/basic/route-name',
    fn($r) => is_ok($r) && ($r['body']['name'] ?? null) === 'basic.route-name', 'name=basic.route-name');
expect($client, 'TC-R13', 'method-level Group prefix', 'GET', '/method-scope/basic/method-group',
    fn($r) => is_ok($r), '200 ok (method-level Group)');
expect($client, 'TC-R14', 'resource index', 'GET', '/res',
    fn($r) => is_ok($r) && ($r['body']['case'] ?? null) === 'resource.index', '200 resource.index');
expect($client, 'TC-R15', 'resource store', 'POST', '/res',
    fn($r) => is_ok($r) && ($r['body']['case'] ?? null) === 'resource.store', '200 resource.store');
expect($client, 'TC-R16', 'resource show', 'GET', '/res/5',
    fn($r) => is_ok($r) && (string) ($r['body']['id'] ?? '') === '5', '200 resource.show id=5');
expect($client, 'TC-R17', 'resource update', 'PUT', '/res/5',
    fn($r) => is_ok($r) && (string) ($r['body']['id'] ?? '') === '5', '200 resource.update id=5');
expect($client, 'TC-R18', 'resource destroy', 'DELETE', '/res/5',
    fn($r) => is_ok($r) && (string) ($r['body']['id'] ?? '') === '5', '200 resource.destroy id=5');
expect($client, 'TC-R19', 'invokable-style route', 'GET', '/single',
    fn($r) => is_ok($r) && ($r['body']['case'] ?? null) === 'single', '200 case=single');
expect($client, 'TC-R20', 'unknown route 404', 'GET', '/no-such-route',
    fn($r) => $r['status'] === 404, '404');

// --------------------------------------------------- interceptors / validation ---
expect($client, 'TC-V01', 'required validation reject', 'POST', '/intercept/validate',
    fn($r) => is_rejected($r) && str_contains((string) ($r['body']['msg'] ?? ''), '留言'), 'code!=0 msg contains 留言');
expect($client, 'TC-V02', 'required validation accept', 'POST', '/intercept/validate',
    fn($r) => is_ok($r), '200 ok', ['message' => 'hello']);
expect($client, 'TC-V03', 'batch validation reject', 'POST', '/intercept/validate-batch',
    fn($r) => is_rejected($r), 'code!=0');
expect($client, 'TC-V04', 'custom Validate class reject', 'POST', '/intercept/validate-class',
    fn($r) => is_rejected($r), 'code!=0 for <script>', ['message' => '<script>x</script>']);
expect($client, 'TC-V05', 'custom Validate class accept', 'POST', '/intercept/validate-class',
    fn($r) => is_ok($r), '200 ok', ['message' => 'safe']);
expect($client, 'TC-V06', 'independent Required attribute', 'POST', '/intercept/validate-attr',
    fn($r) => is_rejected($r), 'code!=0 when username missing');
expect($client, 'TC-V07', 'parameter Between valid', 'GET', '/intercept/param/1',
    fn($r) => is_ok($r) && ($r['body']['id'] ?? null) === 1, '200 id=1');
expect($client, 'TC-V08', 'parameter Between rejects 123 (3 digits)', 'GET', '/intercept/param/123',
    fn($r) => is_rejected($r), 'code!=0 (id=123 outside 1-2 digits)');

// ------------------------------------------------------------------- locks ---
$out = concurrent($client, '/intercept/lock', ['id' => '21']);
record('TC-L01', 'SyncLock suffix by post.id', ok_count($out) === 1 && rejected_count($out) === 1,
    '1 success / 1 locked', ['ok' => ok_count($out), 'locked' => rejected_count($out), 'bodies' => array_column($out, 'body')]);

$out = concurrent($client, '/intercept/lock', ['id' => '23', 'other' => 'x']);
record('TC-L02', 'SyncLock suffix tolerates extra fields', ok_count($out) >= 1,
    'at least 1 success', ['bodies' => array_column($out, 'body')]);

$out = [
    $client->request('POST', '/intercept/lock', ['id' => '23']),
    $client->request('POST', '/intercept/lock', ['id' => '24']),
];
record('TC-L03', 'SyncLock different ids not blocked',
    is_ok($out[0]) && is_ok($out[1]), 'both 200 ok', array_column($out, 'body'));

$out = [
    $client->request('POST', '/intercept/lock-once'),
    $client->request('POST', '/intercept/lock-once'),
];
record('TC-L04', 'SyncLock once keeps lock', !is_ok($out[1]),
    'second request locked', array_column($out, 'body'));

$out = concurrent($client, '/intercept/lock-token', [], ['token' => 'same-token']);
record('TC-L05', 'SyncLock by header token', ok_count($out) === 1 && rejected_count($out) === 1,
    '1 success / 1 locked', ['ok' => ok_count($out), 'locked' => rejected_count($out), 'bodies' => array_column($out, 'body')]);

$out = [
    $client->request('POST', '/intercept/lock-token', [], ['token' => 't-a']),
    $client->request('POST', '/intercept/lock-token', [], ['token' => 't-b']),
];
record('TC-L06', 'SyncLock different tokens', is_ok($out[0]) && is_ok($out[1]),
    'both 200 ok', array_column($out, 'body'));

$out = concurrent($client, '/intercept/lock-custom', []);
$codes = [];
foreach ($out as $r) {
    if (is_array($r['body']) && isset($r['body']['code'])) {
        $codes[] = $r['body']['code'];
    }
}
record('TC-L07', 'SyncLock custom response code', in_array(418, $codes, true),
    'locked response code=418', $codes);

// ------------------------------------------------------ injection / context ---
expect($client, 'TC-D01', 'Env/Value/Input/Inject properties', 'GET', '/inject/props?a=1',
    fn($r) => is_ok($r)
        && ($r['body']['env'] ?? null) === 'local'
        && ($r['body']['debug'] ?? null) === true
        && ($r['body']['marker'] ?? null) === 'checker-passed'
        && ($r['body']['token'] ?? null) === 'abc'
        && (string) ($r['body']['allInput']['a'] ?? '') === '1',
    'env=local debug=true marker=checker-passed token=abc allInput.a=1',
    null, ['token' => 'abc'], 'GET /inject/props?a=1');

expect($client, 'TC-D02', 'parameter Autowired/Inject', 'GET', '/inject/param-inject?params[x]=9',
    fn($r) => is_ok($r)
        && is_array($r['body']['params'] ?? null)
        && (string) ($r['body']['params']['x'] ?? '') === '9'
        && ($r['body']['token'] ?? null) === 'tk',
    'params.x=9 token=tk', null, ['token' => 'tk']);

expect($client, 'TC-D03', 'Injection::bindAndRefresh', 'GET', '/inject/refresh',
    fn($r) => is_ok($r) && ($r['body']['before'] ?? null) === 'rf'
        && ($r['body']['after'] ?? null) === 'refreshed-token',
    'before=rf after=refreshed-token', null, ['token' => 'rf']);

expect($client, 'TC-D04', 'interface proxy + impl property injection', 'GET', '/inject/proxy?value=hi',
    fn($r) => is_ok($r) && ($r['body']['result']['value'] ?? null) === 'hi'
        && ($r['body']['result']['marker'] ?? null) === 'checker-passed',
    'proxy result value=hi marker=checker-passed');

$r1 = $client->request('POST', '/inject/context', ['value' => 'alpha']);
$r2 = $client->request('POST', '/inject/context', ['value' => 'beta']);
record('TC-D05', 'Context scoped cross-request isolation',
    is_ok($r1) && is_ok($r2)
        && is_array($r1['body']) && array_key_exists('before', $r1['body']) && $r1['body']['before'] === null
        && is_array($r2['body']) && array_key_exists('before', $r2['body']) && $r2['body']['before'] === null,
    'before=null in every request', array_column([$r1, $r2], 'body'));

$r1 = $client->request('GET', '/inject/singleton');
$r2 = $client->request('GET', '/inject/singleton');
record('TC-D06', 'SingletonTrait request isolation',
    is_ok($r1) && is_ok($r2)
        && ($r1['body']['hits'] ?? null) === 1 && ($r2['body']['hits'] ?? null) === 1,
    'hits=1 per request', array_column([$r1, $r2], 'body'));

expect($client, 'TC-D07', 'RedisClient singleton with password', 'GET', '/inject/redis',
    fn($r) => is_ok($r) && ($r['body']['ping'] ?? null) === true, 'ping=true');
expect($client, 'TC-D08', 'header value injection via Inject', 'GET', '/inject/header-attr',
    fn($r) => is_ok($r) && ($r['body']['header'] ?? null) === 'hv', 'header=hv', null, ['x-demo' => 'hv']);

annotation_test_output([
    'mode' => $MODE,
    'base' => $BASE,
    'total' => count($RESULTS),
    'passed' => count(array_filter($RESULTS, static fn($r) => $r['status'] === 'PASS')),
    'failed' => count(array_filter($RESULTS, static fn($r) => $r['status'] === 'FAIL')),
    'cases' => $RESULTS,
]);

