<?php
declare (strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils;

use Crastlin\LaravelAnnotation\Facades\Singleton;
use Crastlin\LaravelAnnotation\Utils\Redis\CoroutineRedisConnection;
use Crastlin\LaravelAnnotation\Utils\Redis\CoroutineRedisPool;
use Crastlin\LaravelAnnotation\Utils\Redis\PhpRedisConnection;
use Crastlin\LaravelAnnotation\Utils\Redis\RedisConnection;
use Crastlin\LaravelAnnotation\Utils\Singleton\Releasable;
use Crastlin\LaravelAnnotation\Utils\Traits\RedisClientTrait;

final class RedisClient implements Releasable
{
    use RedisClientTrait;

    protected array $options = [
        'host' => '127.0.0.1',
        'port' => 6379,
        'password' => '',
        'db' => 0,
        'coroutineUnique' => '',
        'timeout' => 5,
        'read_timeout' => 1,
        'write_timeout' => 1,
        'expire' => 0,
        'persistent' => false,
        'prefix' => '',
        'pool_size' => 32,
    ];

    private RedisConnection $connection;

    /**
     * hash的key
     */
    private string $singleKey;

    function __construct(array $options)
    {
        if (!empty($options)) {
            $this->options = array_merge($this->options, $options);
        }
        $this->connection = $this->makeConnection();
    }

    /**
     * Select the concrete connection for the current runtime:
     * - Swoole coroutine mode -> pooled Swoole\Coroutine\Redis
     * - everything else (FPM / RoadRunner / FrankenPHP / blocking Swoole) -> phpredis
     */
    protected function makeConnection(): RedisConnection
    {
        if (Runtime::inSwooleCoroutine()) {
            $pool = new CoroutineRedisPool($this->options, (int)($this->options['pool_size'] ?? 32));
            return new CoroutineRedisConnection($pool->get(), $pool);
        }
        return PhpRedisConnection::create($this->options);
    }

    /**
     * get redis singleton. The cached client lives in the runtime-selected
     * store (process-scoped or coroutine-scoped).
     */
    static function singleton(?int $select = null, ?array $options = []): self
    {
        $options = !empty($options) ? $options : config('annotation.redis.master');
        $options['db'] = !is_null($select) ? $select : (!empty($options['db']) ? (int)$options['db'] : 0);
        // 缓存 key 纳入完整连接选项（含 password/prefix/persistent/timeout），
        // 避免同 host:port:db 但不同凭据/前缀的配置互相复用（原 M4）。
        $rk = "redis_client_" . md5(serialize($options));
        $instance = Singleton::exists($rk) ? Singleton::get($rk) : null;
        if (!$instance) {
            $instance = new self($options);
            Singleton::set($rk, $instance);
        } elseif (Runtime::isFrankenPHP() && !$instance->ping()) {
            // Long-lived worker thread: reconnect a silently dropped socket.
            $instance->reconnect();
        }
        return $instance;
    }

    /** Recreate the underlying connection (e.g. after a stale FrankenPHP socket). */
    public function reconnect(): void
    {
        // 先关闭旧 socket 再重建，避免长驻线程断线重连时泄漏连接（原 M3）。
        try {
            $this->connection->close();
        } catch (\Throwable) {
            // 连接已失效时 close 可能抛错，忽略
        }
        $this->connection = $this->makeConnection();
    }

    /** Health probe used by FrankenPHP before handing out a reused connection. */
    public function ping(): bool
    {
        return $this->connection->ping();
    }

    /** Return a borrowed coroutine connection when the coroutine ends. */
    public function release(): void
    {
        if ($this->connection instanceof Releasable)
            $this->connection->release();
    }

    /**
     * get redis connection (runtime-appropriate client).
     */
    public function getInstance(): RedisConnection
    {
        return $this->connection;
    }

    /**
     * Expose the native phpredis client for code that still requires \Redis.
     * Only available outside Swoole coroutine mode.
     */
    public function getRaw(): ?\Redis
    {
        return $this->connection instanceof PhpRedisConnection ? $this->connection->raw() : null;
    }
}
