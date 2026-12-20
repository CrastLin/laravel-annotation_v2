<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Redis;

/**
 * Worker-local pool of coroutine-safe Redis clients.
 *
 * Two backends are supported:
 * - Swoole 4.x / 5.x ship `Swoole\Coroutine\Redis`; it is used directly.
 * - Swoole 6+ removed that class, so exclusive phpredis connections are used
 *   instead. Each connection is borrowed by exactly one coroutine at a time,
 *   which keeps data correct even when phpredis sockets are not hooked.
 *
 * Connections are borrowed by CoroutineRedisConnection and returned
 * automatically when the coroutine ends via CoroutineStore::release().
 */
final class CoroutineRedisPool
{
    /** @var array<string, array<int, object>> */
    private static array $idle = [];

    /** @var array<string, int> */
    private static array $created = [];

    public function __construct(
        protected array $options = [],
        protected int $maxConnections = 32
    ) {
    }

    /**
     * Whether the runtime ships a native coroutine Redis client.
     */
    public static function hasNativeClient(): bool
    {
        return class_exists(\Swoole\Coroutine\Redis::class);
    }

    public function get(): object
    {
        $key = $this->key();
        if (!empty(self::$idle[$key])) {
            $redis = array_pop(self::$idle[$key]);
            // 借出前健康探测：服务端已关闭的空闲连接不可直接交给协程（原 M6）。
            if (!$this->healthy($redis)) {
                try { $redis->close(); } catch (\Throwable) {}
                self::$created[$key] = max(0, $this->created($key) - 1);
                return $this->createConnectionTracked($key);
            }
            return $redis;
        }
        if (($this->created($key)) >= $this->maxConnections) {
            // Pool exhausted: transient connection, not shared. Counted so
            // stats()/maxConnections stay accurate (原 M6).
            return $this->createConnectionTracked($key);
        }
        return $this->createConnectionTracked($key);
    }

    /** 创建一个连接并计入 created 计数。 */
    private function createConnectionTracked(string $key): object
    {
        self::$created[$key] = $this->created($key) + 1;
        return $this->createConnection();
    }

    /** 连接健康探测：尽力 ping，不支持 ping 的客户端视为健康。 */
    private function healthy(object $redis): bool
    {
        if (!method_exists($redis, 'ping'))
            return true;
        try {
            return (bool)$redis->ping();
        } catch (\Throwable) {
            return false;
        }
    }

    public function put(object $redis): void
    {
        $key = $this->key();
        if (count(self::$idle[$key] ?? []) < $this->maxConnections) {
            self::$idle[$key][] = $redis;
            return;
        }
        try {
            $redis->close();
        } catch (\Throwable) {
        }
        self::$created[$key] = max(0, $this->created($key) - 1);
    }

    /**
     * Pool counters for observability and tests.
     * @return array{idle:int, created:int}
     */
    public function stats(): array
    {
        $key = $this->key();
        return [
            'idle' => count(self::$idle[$key] ?? []),
            'created' => $this->created($key),
        ];
    }

    protected function created(string $key): int
    {
        return self::$created[$key] ?? 0;
    }

    protected function key(): string
    {
        return md5(($this->options['host'] ?? '127.0.0.1') . ':' .
            ($this->options['port'] ?? 6379) . ':' . ($this->options['db'] ?? 0));
    }

    protected function createConnection(): object
    {
        if (self::hasNativeClient()) {
            /** @var class-string $class */
            $class = \Swoole\Coroutine\Redis::class;
            $redis = new $class();
            $redis->connect(
                (string)($this->options['host'] ?? '127.0.0.1'),
                (int)($this->options['port'] ?? 6379),
                (float)($this->options['timeout'] ?? 1)
            );
            if (!empty($this->options['password']))
                $redis->auth((string)$this->options['password']);
            if (!empty($this->options['db']))
                $redis->select((int)$this->options['db']);
            return $redis;
        }
        // phpredis fallback: reused exclusively by one coroutine at a time.
        return PhpRedisConnection::create($this->options)->raw();
    }

    public static function reset(): void
    {
        foreach (self::$idle as $list) {
            foreach ($list as $redis) {
                try {
                    $redis->close();
                } catch (\Throwable) {
                }
            }
        }
        self::$idle = [];
        self::$created = [];
    }
}
