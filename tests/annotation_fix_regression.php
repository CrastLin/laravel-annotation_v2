<?php
declare(strict_types=1);

/**
 * Regression test suite for the 4 audit issues fixed in v2.0.8beta:
 *  1. Service-layer SyncLock wrapping the business call (not released before business).
 *  2. Uniform parameter injection/validation across controllers, array parameter key preservation,
 *     and parameter validation running before lock acquisition in Service chain.
 *  3. Route placeholders ({id}) included in method-level validation data.
 *  4. Repeatable Middleware / Group merging and real Validate contract delegation.
 *
 * Usage: php tests/annotation_fix_regression.php <baseUrl> <mode>
 */

require_once __DIR__ . '/bootstrap.php';

use Crastlin\LaravelAnnotation\Tests\Support\HttpClient;

$context = annotation_test_context($argv);
/** @var HttpClient $client */
$client = $context['client'];
$BASE = rtrim((string)$context['base'], '/');
$MODE = $context['mode'];

$RESULTS = [];

function recordFx(string $id, string $name, bool $ok, mixed $expected, mixed $actual, string $note = ''): void
{
    global $RESULTS;
    $RESULTS[] = [
        'id' => $id,
        'name' => $name,
        'status' => $ok ? 'PASS' : 'FAIL',
        'expected' => $expected,
        'actual' => [
            'status' => $actual['status'] ?? 0,
            'body' => $actual['body'] ?? null,
            'headers' => array_intersect_key($actual['headers'] ?? [], array_flip(['x-checker', 'x-checker-two'])),
        ],
        'note' => $note,
    ];
}

function fxRequest(string $base, string $method, string $path, mixed $data = null, array $headers = []): array
{
    $url = $base . $path;
    $ch = curl_init();
    $method = strtoupper($method);
    if ($method === 'GET' && is_array($data) && !empty($data)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($data);
        $body = null;
    } elseif (is_array($data)) {
        $body = http_build_query($data);
    } else {
        $body = $data !== null ? (string)$data : null;
    }

    $headerLines = ['Accept: application/json'];
    if ($body !== null) {
        $headerLines[] = is_array($data) ? 'Content-Type: application/x-www-form-urlencoded' : 'Content-Type: application/json';
    }
    foreach ($headers as $k => $v) {
        $headerLines[] = "{$k}: {$v}";
    }

    $responseHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headerLines,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 25,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    if ($raw === false) {
        return ['status' => 0, 'body' => ['error' => 'curl failed'], 'headers' => [], 'raw' => ''];
    }
    $rawHeaders = substr((string)$raw, 0, $headerSize);
    foreach (explode("\r\n", $rawHeaders) as $line) {
        if (str_contains($line, ':')) {
            [$hk, $hv] = explode(':', $line, 2);
            $responseHeaders[strtolower(trim($hk))] = trim($hv);
        }
    }
    $bodyStr = substr((string)$raw, $headerSize);
    $decoded = json_decode($bodyStr, true);

    return ['status' => $status, 'body' => $decoded ?? ['raw' => substr($bodyStr, 0, 300)], 'headers' => $responseHeaders, 'raw' => $bodyStr];
}

function fxConcurrent(string $base, array $specs): array
{
    $mh = curl_multi_init();
    $handles = [];
    $results = array_fill(0, count($specs), null);
    foreach ($specs as $i => $spec) {
        $ch = curl_init($base . $spec['path']);
        $body = isset($spec['data']) && is_array($spec['data']) ? http_build_query($spec['data']) : null;
        $headers = ['Accept: application/json'];
        if ($body !== null) $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        foreach (($spec['headers'] ?? []) as $k => $v) $headers[] = "{$k}: {$v}";
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($spec['method']),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_multi_add_handle($mh, $ch);
        $handles[$i] = $ch;
    }
    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running && $status === CURLM_OK) {
            curl_multi_select($mh, 0.05);
        }
    } while ($running && $status === CURLM_OK);

    foreach ($handles as $i => $ch) {
        $raw = (string)curl_multi_getcontent($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $results[$i] = ['status' => $code, 'body' => json_decode($raw, true) ?? ['raw' => substr($raw, 0, 200)]];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $results;
}

function fxOk(array $r): bool
{
    return ($r['status'] ?? 0) === 200 && is_array($r['body'] ?? null) && ($r['body']['ok'] ?? null) === true;
}

function fxRejected(array $r): bool
{
    return ($r['status'] ?? 0) === 200 && is_array($r['body'] ?? null)
        && isset($r['body']['code']) && is_int($r['body']['code']) && $r['body']['code'] !== 0;
}

function clearLocks(string $base): void
{
    fxRequest($base, 'POST', '/audit/clear-locks');
}

// ============================================================
// 1. Service SyncLock lifecycle
// ============================================================
clearLocks($BASE);
$r = fxRequest($BASE, 'POST', '/audit/service-lock', ['ms' => 200]);
recordFx('FX-L01', 'Service business executes inside held lock and releases afterwards',
    fxOk($r) && ($r['body']['data']['lockExistsDuring'] ?? null) === true && ($r['body']['lockExistsAfter'] ?? null) === false,
    'lockExistsDuring=true, lockExistsAfter=false', $r);

clearLocks($BASE);
$out = fxConcurrent($BASE, [
    ['method' => 'POST', 'path' => '/audit/service-lock', 'data' => ['ms' => 700]],
    ['method' => 'POST', 'path' => '/audit/service-lock', 'data' => ['ms' => 700]],
]);
$okCnt = count(array_filter($out, 'fxOk'));
$lockRejected = array_filter($out, static fn($r) => ($r['body']['code'] ?? 0) === 503);
recordFx('FX-L02', 'Concurrent Service SyncLock calls mutually exclusive inside lock',
    $okCnt === 1 && count($lockRejected) === 1 && in_array('NOSUFFIX_BUSY', array_map(static fn($r) => $r['body']['msg'] ?? '', $lockRejected), true),
    'exactly 1 ok and 1 NOSUFFIX_BUSY(503)', ['status' => 200, 'body' => array_column($out, 'body')]);

clearLocks($BASE);
$r1 = fxRequest($BASE, 'POST', '/audit/service-lock-throw');
$r2 = fxRequest($BASE, 'POST', '/audit/service-lock', ['ms' => 50]);
recordFx('FX-L03', 'Exception in Service business releases lock immediately in finally',
    fxOk($r1) && ($r1['body']['threw'] ?? null) === true && ($r1['body']['lockExistsAfterCatch'] ?? null) === false && fxOk($r2),
    'threw=true, lockExistsAfterCatch=false, subsequent call ok',
    ['status' => 200, 'body' => ['throw' => $r1['body'], 'after' => $r2['body']]]);

clearLocks($BASE);
$o1 = fxRequest($BASE, 'POST', '/audit/service-lock', ['ms' => 50]);
$o2 = fxRequest($BASE, 'POST', '/audit/service-lock', ['ms' => 50]);
recordFx('FX-L04', 'Sequential Service calls with same lock both succeed after release',
    fxOk($o1) && fxOk($o2), 'both ok', ['status' => 200, 'body' => [$o1['body'], $o2['body']]]);

clearLocks($BASE);
$pBadWhileLocked = fxRequest($BASE, 'POST', '/audit/service-lock-order', ['hold' => 1, 'name' => '']);
$pOkWhileLocked = fxRequest($BASE, 'POST', '/audit/service-lock-order', ['hold' => 1, 'name' => 'valid']);
clearLocks($BASE);
$pBadUnlocked = fxRequest($BASE, 'POST', '/audit/service-lock-order', ['hold' => 0, 'name' => '']);
$pOkUnlocked = fxRequest($BASE, 'POST', '/audit/service-lock-order', ['hold' => 0, 'name' => 'ok-name']);
clearLocks($BASE);

recordFx('FX-L05', 'Parameter validation runs BEFORE lock acquisition in Service chain',
    ($pBadWhileLocked['body']['ok'] ?? null) === false
        && ($pBadWhileLocked['body']['code'] ?? null) === 500
        && ($pBadWhileLocked['body']['err'] ?? null) === 'ORDER_PARAM_INVALID'
        && ($pBadWhileLocked['body']['lockValue'] ?? null) === 'external-holder'
        && ($pBadUnlocked['body']['ok'] ?? null) === false
        && ($pBadUnlocked['body']['err'] ?? null) === 'ORDER_PARAM_INVALID'
        && empty($pBadUnlocked['body']['lockValue']),
    'param error ORDER_PARAM_INVALID even when lock held; no lock created/touched',
    ['status' => 200, 'body' => ['badWhileLocked' => $pBadWhileLocked['body'], 'badUnlocked' => $pBadUnlocked['body']]]);

recordFx('FX-L06', 'Lock conflict reported after parameter validation passes (and valid call succeeds unlocked)',
    ($pOkWhileLocked['body']['ok'] ?? null) === false
        && ($pOkWhileLocked['body']['code'] ?? null) === 503
        && ($pOkWhileLocked['body']['err'] ?? null) === 'ORDER_LOCKED'
        && fxOk($pOkUnlocked),
    'locked=503 ORDER_LOCKED, unlocked ok',
    ['status' => 200, 'body' => ['okWhileLocked' => $pOkWhileLocked['body'], 'okUnlocked' => $pOkUnlocked['body']]]);

$vBad = fxRequest($BASE, 'POST', '/audit/service-method-validation', ['code' => 9]);
$vGood = fxRequest($BASE, 'POST', '/audit/service-method-validation', ['code' => 2]);
recordFx('FX-L07', 'Service method-level validation sees resolved method arguments',
    ($vBad['body']['ok'] ?? null) === false
        && ($vBad['body']['err'] ?? null) === 'code只能为1或2'
        && fxOk($vGood) && ($vGood['body']['data']['code'] ?? null) === 2,
    'code=9 rejected with rule message, code=2 ok',
    ['status' => 200, 'body' => [$vBad['body'], $vGood['body']]]);

// ============================================================
// 2. Parameter validation & injection chain consistency
// ============================================================
$r = fxRequest($BASE, 'POST', '/plain/param', ['age' => '3', 'tag' => 'ok']);
recordFx('FX-P01', 'BaseController controller parameter validation accept + int coercion',
    fxOk($r) && ($r['body']['age'] ?? null) === 3 && ($r['body']['tag'] ?? null) === 'ok',
    '200 ok, age int 3, tag ok', $r);

$r = fxRequest($BASE, 'POST', '/plain/param', ['age' => 99, 'tag' => 'ok']);
recordFx('FX-P02', 'BaseController controller parameter Between rejects out-of-range',
    fxRejected($r) && str_contains((string)($r['body']['msg'] ?? ''), '年龄'),
    'code!=0 and msg contains 年龄', $r);

$r = fxRequest($BASE, 'POST', '/plain/param', ['age' => 2]);
recordFx('FX-P03', 'BaseController controller parameter Required rejects missing param',
    fxRejected($r) && ($r['body']['msg'] ?? null) === '标签必填',
    'code!=0 and msg=标签必填', $r);

$r = fxRequest($BASE, 'POST', '/plain/array-param', ['tags' => ['a', 'b']]);
recordFx('FX-P04', 'Array parameter validation accepts valid array (outer field preserved)',
    fxOk($r) && ($r['body']['count'] ?? null) === 2,
    '200 ok count=2', $r);

$r = fxRequest($BASE, 'POST', '/plain/array-param', ['tags' => ['only-one']]);
recordFx('FX-P05', 'Array parameter Size rule rejects wrong element count (field key not lost)',
    fxRejected($r), 'code!=0', $r);

$r = fxRequest($BASE, 'GET', '/plain/param-inject', null, ['x-trace' => 'trace-abc']);
recordFx('FX-P06', 'BaseController controller parameter injection (Autowired service + Header) works',
    fxOk($r) && ($r['body']['value']['value'] ?? null) === 'param-svc' && ($r['body']['trace'] ?? null) === 'trace-abc',
    'value.value=param-svc trace=trace-abc', $r);

// ============================================================
// 3. Route parameters in method-level validation
// ============================================================
$r = fxRequest($BASE, 'GET', '/plain/route/7');
recordFx('FX-RV01', 'Method validation passes for valid route {id}',
    fxOk($r) && ($r['body']['id'] ?? null) === 7, 'ok id=7', $r);

$r = fxRequest($BASE, 'GET', '/plain/route/123');
recordFx('FX-RV02', 'Method validation rejects out-of-range route {id} (not in request body)',
    fxRejected($r) && ($r['body']['msg'] ?? null) === '路由ID长度必须在1到2位之间',
    'code!=0 msg=路由ID长度必须在1到2位之间', $r);

$r1 = fxRequest($BASE, 'GET', '/plain/route/123?id=1');
$r2 = fxRequest($BASE, 'GET', '/plain/route/8?id=999');
recordFx('FX-RV03', 'Route param validation cannot be bypassed by query ?id= and prefers route value',
    fxRejected($r1) && fxOk($r2) && ($r2['body']['id'] ?? null) === 8,
    '/route/123?id=1 rejected, /route/8?id=999 ok',
    ['status' => 200, 'body' => [$r1['body'], $r2['body']]]);

// ============================================================
// 4. Middleware / Group repeatability and Validate contract
// ============================================================
$r = fxRequest($BASE, 'GET', '/stack/both');
recordFx('FX-M01', 'Stacked #[Middleware] attributes merge class Group + class Middleware + method Middleware',
    fxOk($r)
        && ($r['body']['marker1'] ?? null) === 'checker-passed'
        && ($r['body']['marker2'] ?? null) === 'checker-two-passed'
        && ($r['headers']['x-checker'] ?? null) === 'yes'
        && ($r['headers']['x-checker-two'] ?? null) === 'yes',
    'both markers and both X-Checker* headers present', $r);

$r = fxRequest($BASE, 'GET', '/stack/group-merge');
recordFx('FX-M02', 'Group middleware merges with Middleware attribute instead of being replaced/ignored',
    fxOk($r)
        && ($r['body']['marker1'] ?? null) === 'checker-passed'
        && ($r['body']['marker2'] ?? null) === 'checker-two-passed'
        && ($r['headers']['x-checker'] ?? null) === 'yes'
        && ($r['headers']['x-checker-two'] ?? null) === 'yes',
    'both markers and both X-Checker* headers present', $r);

$vResp = fxRequest($BASE, 'GET', '/audit/validate-contract');
$checks = is_array($vResp['body']['checks'] ?? null) ? $vResp['body']['checks'] : [];
$i = 1;
foreach ($checks as $checkName => $passed) {
    recordFx(sprintf('FX-V%02d', $i++), "Validate contract: {$checkName}", $passed === true, true, [
        'status' => $vResp['status'],
        'body' => ['check' => $passed, 'detail' => $vResp['body']['details'][$checkName] ?? null],
    ]);
}
if (empty($checks)) {
    recordFx('FX-V01', 'Validate contract endpoint reachable and returns checks', false, 'checks non-empty', $vResp);
}

annotation_test_output([
    'mode' => $MODE,
    'base' => $BASE,
    'suite' => 'fix-regression',
    'total' => count($RESULTS),
    'passed' => count(array_filter($RESULTS, static fn($r) => $r['status'] === 'PASS')),
    'failed' => count(array_filter($RESULTS, static fn($r) => $r['status'] === 'FAIL')),
    'cases' => $RESULTS,
]);
