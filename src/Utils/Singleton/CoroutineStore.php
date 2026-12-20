<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Singleton;

use Crastlin\LaravelAnnotation\Utils\Runtime;

/**
 * Coroutine-scoped store for Swoole in true coroutine mode.
 *
 * PHP static properties are shared by every coroutine inside one worker
 * process. Keying the buckets by coroutine id gives each in-flight request
 * its own isolated values and allows borrowed resources (e.g. a Redis
 * connection checked out from a pool) to be returned when the coroutine
 * finishes, instead of leaking into the next request.
 */
final class CoroutineStore implements Store
{
    /** @var array<int, array<string, mixed>> */
    private static array $buckets = [];

    /** @var array<int, bool> */
    private static array $deferred = [];

    private function cid(): int
    {
        return Runtime::coroutineId();
    }

    private function &bucket(): array
    {
        $cid = $this->cid();
        if (!isset(self::$buckets[$cid])) {
            self::$buckets[$cid] = [];
            $this->deferRelease($cid);
        }
        return self::$buckets[$cid];
    }

    private function deferRelease(int $cid): void
    {
        if ($cid <= 0 || isset(self::$deferred[$cid])) {
            return;
        }
        self::$deferred[$cid] = true;
        // 实际调用的是静态方法 \Swoole\Coroutine::defer()，守卫应与之对齐；
        // function_exists('Swoole\Coroutine\defer') 只在部分构建中为真（原 C1 健壮性）。
        if (Runtime::isSwooleLoaded() && method_exists(\Swoole\Coroutine::class, 'defer')) {
            \Swoole\Coroutine::defer(static function () use ($cid) {
                self::releaseBucket($cid);
            });
        }
    }

    private static function releaseBucket(int $cid): void
    {
        foreach (self::$buckets[$cid] ?? [] as $value) {
            if ($value instanceof Releasable) {
                $value->release();
            }
        }
        unset(self::$buckets[$cid], self::$deferred[$cid]);
    }

    public function exists(string $name): bool
    {
        $bucket = &$this->bucket();
        return isset($bucket[$name]);
    }

    public function get(string $name): mixed
    {
        $bucket = &$this->bucket();
        return $bucket[$name] ?? null;
    }

    public function set(string $name, mixed $value): void
    {
        $bucket = &$this->bucket();
        $bucket[$name] = $value;
    }

    public function unset(string $name): void
    {
        $bucket = &$this->bucket();
        unset($bucket[$name]);
    }

    public function clear(): void
    {
        self::releaseBucket($this->cid());
    }

    public function release(): void
    {
        self::releaseBucket($this->cid());
    }
}
