<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Redis;

/**
 * Adapter over the phpredis (\Redis) extension.
 */
final class PhpRedisConnection implements RedisConnection
{
    public function __construct(protected \Redis $redis)
    {
    }

    /**
     * Create and connect a phpredis client with sane timeouts. In FrankenPHP
     * (long-lived worker threads) a healthy, bounded timeout plus keepalive
     * prevents a silently dropped socket from hanging a worker forever.
     */
    public static function create(array $options): self
    {
        // ext-redis is optional at install time, so fail with an actionable
        // message instead of a "Class Redis not found" fatal error.
        if (!extension_loaded('redis'))
            throw new \RuntimeException('The "redis" PHP extension is required by the built-in Redis features (locks, node cache or RedisClient). Install ext-redis, or disable those features.');
        $redis = new \Redis();
        $timeout = (float)($options['timeout'] ?? 5);
        $persistentId = 'persistent_id_' . md5(serialize($options));
        if (!empty($options['persistent'])) {
            // 尊重用户配置的 timeout，不再强制抬升到 2.5s（原 L5）。
            $redis->pconnect((string)$options['host'], (int)$options['port'], max($timeout, 0.001), $persistentId);
        } else {
            $redis->connect((string)$options['host'], (int)$options['port'], max($timeout, 0.001));
        }
        // Bounded read/write timeouts keep a silently dropped socket (common in
        // long-lived worker threads) from blocking a request forever. Defaults
        // follow the connect timeout instead of an aggressive one second so
        // that heavy load does not trip spurious read errors.
        $redis->setOption(\Redis::OPT_READ_TIMEOUT, (float)($options['read_timeout'] ?? $timeout));
        if (defined('Redis::OPT_WRITE_TIMEOUT'))
            $redis->setOption(\Redis::OPT_WRITE_TIMEOUT, (float)($options['write_timeout'] ?? $timeout));
        if ('' !== (string)($options['password'] ?? ''))
            $redis->auth((string)$options['password']);
        if (!empty($options['db']))
            $redis->select((int)$options['db']);
        return new self($redis);
    }

    public function set(string $key, mixed $value, ?array $options = null): bool
    {
        // Passing an empty options array to phpredis is tolerated, but omitting
        // it entirely keeps compatibility with every phpredis release.
        return $options === null || $options === []
            ? (bool)$this->redis->set($key, $value)
            : (bool)$this->redis->set($key, $value, $options);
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
            return (bool)$this->redis->ping();
        } catch (\Throwable) {
            return false;
        }
    }

    public function close(): void
    {
        try {
            $this->redis->close();
        } catch (\Throwable) {
            // already closed
        }
    }

    public function raw(): \Redis
    {
        return $this->redis;
    }

    /**
     * BC 兼容（原 H3）：v2.0.6 及更早版本 getInstance() 返回 \Redis，下游直接调用
     * hSet/zAdd/expire 等命令。此处把未知方法透明转发到底层 phpredis，避免升级后 fatal。
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->redis->{$name}(...$arguments);
    }
}
