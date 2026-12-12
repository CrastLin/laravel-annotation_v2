<?php

declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Tests\Support;

/**
 * Lightweight HTTP client for the annotation integration test suite.
 *
 * Mirrors the behaviour of the original Python helper in tests/annotation_http_suite.py:
 *  - form payloads are urlencoded, JSON payloads are raw encoded;
 *  - HTTP errors still return their status and body;
 *  - network errors return status 0 with an {"error": ...} body.
 *
 * Concurrency is provided by ext-curl's multi interface, equivalent to the
 * ThreadPoolExecutor used by the Python scripts.
 */
final class HttpClient
{
    private string $base;

    private int $timeout;

    public function __construct(string $base, int $timeout = 20)
    {
        $this->base = rtrim($base, '/');
        $this->timeout = $timeout;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status:int, body:mixed, raw:string}
     */
    public function request(string $method, string $path, mixed $data = null, array $headers = []): array
    {
        $url = $this->base . $path;
        $ch = $this->createHandle($method, $url, $data, $headers);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'body' => ['error' => $error], 'raw' => ''];
        }

        return self::decode($status, (string) $raw);
    }

    /**
     * Run the same request $times times concurrently.
     *
     * @param array<string, string> $headers
     * @param list<array{status:int, body:mixed, raw:string}> $results
     *
     * @return list<array{status:int, body:mixed, raw:string}>
     */
    public function concurrent(string $method, string $path, mixed $data, ?array $headers, int $times): array
    {
        $specs = [];
        for ($i = 0; $i < $times; $i++) {
            $specs[] = ['method' => $method, 'path' => $path, 'data' => $data, 'headers' => $headers];
        }

        return $this->multi($specs, $times);
    }

    /**
     * Run requests concurrently with a staggered start, used by the lock-expiry race test.
     *
     * Each spec may contain a `delay` (seconds) keyed relative to the first request.
     *
     * @param list<array{method:string, path:string, data?:mixed, headers?:?array, delay?:float}> $specs
     *
     * @return list<array{status:int, body:mixed, raw:string}>
     */
    public function staggered(array $specs): array
    {
        return $this->multi($specs, count($specs), true);
    }

    /**
     * @param list<array{method:string, path:string, data?:mixed, headers?:?array, delay?:float}> $specs
     *
     * @return list<array{status:int, body:mixed, raw:string}>
     */
    public function multi(array $specs, int $maxConcurrent, bool $staggered = false): array
    {
        $multi = curl_multi_init();
        $queue = array_values($specs);
        $total = count($queue);
        $results = array_fill(0, $total, ['status' => 0, 'body' => ['error' => 'not executed'], 'raw' => '']);
        $handles = [];
        $started = 0;
        $running = 0;
        $clock = microtime(true);

        do {
            while ($started < $total && $running < $maxConcurrent) {
                $spec = $queue[$started];
                if ($staggered && !empty($spec['delay'])) {
                    $due = $clock + (float) $spec['delay'];
                    if (microtime(true) < $due) {
                        break;
                    }
                }
                $ch = $this->createHandle(
                    $spec['method'],
                    $this->base . $spec['path'],
                    $spec['data'] ?? null,
                    $spec['headers'] ?? []
                );
                curl_multi_add_handle($multi, $ch);
                $handles[spl_object_id($ch)] = $started;
                $started++;
                $running++;
            }

            $status = curl_multi_exec($multi, $running);
            if ($status !== CURLM_OK) {
                break;
            }

            while ($info = curl_multi_info_read($multi)) {
                $ch = $info['handle'];
                $chId = spl_object_id($ch);
                $index = $handles[$chId] ?? null;
                $raw = curl_multi_getcontent($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($index !== null) {
                    $results[$index] = self::decode($code, (string) $raw);
                    unset($handles[$chId]);
                }
                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);
            }

            if ($running > 0) {
                curl_multi_select($multi, 0.05);
            } elseif ($started < $total) {
                // Waiting for a staggered request's delay to elapse.
                usleep(20000);
            }
        } while ($running > 0 || $started < $total || !empty($handles));

        curl_multi_close($multi);

        return $results;
    }

    /**
     * @param array<string, string> $headers
     */
    private function createHandle(string $method, string $url, mixed $data, array $headers): \CurlHandle
    {
        $default = ['Accept: application/json'];
        $body = null;

        if (is_array($data)) {
            $body = http_build_query($data);
            $default[] = 'Content-Type: application/x-www-form-urlencoded';
        } elseif ($data !== null) {
            $body = (string) $data;
            $default[] = 'Content-Type: application/json';
        }

        foreach ($headers as $key => $value) {
            $default[] = "{$key}: {$value}";
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $default,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HEADER => false,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        return $ch;
    }

    /**
     * @return array{status:int, body:mixed, raw:string}
     */
    private static function decode(int $status, string $raw): array
    {
        try {
            $body = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $body = ['raw' => substr($raw, 0, 300)];
        }

        return ['status' => $status, 'body' => $body, 'raw' => $raw];
    }
}
