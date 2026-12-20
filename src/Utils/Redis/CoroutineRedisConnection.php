<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Redis;

use Crastlin\LaravelAnnotation\Utils\Singleton\Releasable;

/**
 * Coroutine-scoped Redis adapter.
 *
 * phpredis sockets are not reliably hooked by runtime coroutine enabling, and
 * a single \Redis instance must never be shared across coroutines. This
 * adapter therefore wraps a client that is checked out from a pool for the
 * lifetime of one coroutine and returned via release().
 *
 * The wrapped client is either `Swoole\Coroutine\Redis` (Swoole < 6) or a
 * phpredis `\Redis` (Swoole >= 6, where the native coroutine client was
 * removed). Command differences are normalised here.
 */
final class CoroutineRedisConnection implements RedisConnection, Releasable
{
    private bool $released = false;

    public function __construct(
        protected object $redis,
        protected ?CoroutineRedisPool $pool = null
    ) {
    }

    private function isNative(): bool
    {
        return $this->redis instanceof \Swoole\Coroutine\Redis;
    }

    public function set(string $key, mixed $value, ?array $options = null): bool
    {
        $options = $options ?? [];
        // phpredis accepts the ['nx', 'ex' => N] form natively, so pass it
        // straight through. The native coroutine client only takes a timeout
        // argument, so NX(+EX) is expressed with a Lua script instead.
        if (!$this->isNative()) {
            return $options === []
                ? (bool)$this->redis->set($key, $value)
                : (bool)$this->redis->set($key, $value, $options);
        }
        // px 毫秒向上取整到秒，避免 (int) 截断使 1500ms 变成 1s、锁过早过期（原 L3）。
        $ttl = (int)($options['ex'] ?? (isset($options['px']) ? (int)ceil((float)$options['px'] / 1000) : 0));
        // phpredis accepts flags both as list values (['nx','ex'=>10]) and as
        // keys (['nx' => true]); honour both so locking stays atomic.
        $nx = in_array('nx', $options, true) || !empty($options['nx']);
        if ($nx) {
            $script = $ttl > 0
                ? "if redis.call('set', KEYS[1], ARGV[1], 'NX', 'EX', ARGV[2]) then return 1 else return 0 end"
                : "if redis.call('set', KEYS[1], ARGV[1], 'NX') then return 1 else return 0 end";
            $arguments = $ttl > 0 ? [$key, $value, $ttl] : [$key, $value];
            return (bool)$this->redis->eval($script, $arguments, 1);
        }
        return $ttl > 0 ? (bool)$this->redis->set($key, $value, $ttl) : (bool)$this->redis->set($key, $value);
    }

    public function get(string $key): mixed
    {
        return $this->redis->get($key);
    }

    public function del(string $key): int
    {
        return (int)$this->redis->del($key);
    }

    public function eval(string $script, array $arguments = [], int $numKeys = 0): mixed
    {
        return $this->redis->eval($script, $arguments, $numKeys);
    }

    public function ping(): bool
    {
        try {
            $result = $this->redis->ping();
            return $result === true || $result === 'PONG' || $result === '+PONG';
        } catch (\Throwable) {
            return false;
        }
    }

    public function close(): void
    {
        $this->released = true;
        try {
            $this->redis->close();
        } catch (\Throwable) {
            // already closed
        }
    }

    public function release(): void
    {
        if ($this->released) {
            return;
        }
        $this->released = true;
        $this->pool?->put($this->redis);
    }
}
