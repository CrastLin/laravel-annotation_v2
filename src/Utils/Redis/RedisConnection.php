<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Redis;

/**
 * Minimal Redis command surface used by this package. Both phpredis and
 * Swoole\Coroutine\Redis are adapted behind it so callers do not depend on a
 * concrete client class.
 */
interface RedisConnection
{
    public function set(string $key, mixed $value, ?array $options = null): bool;

    public function get(string $key): mixed;

    public function del(string $key): int;

    public function eval(string $script, array $arguments = [], int $numKeys = 0): mixed;

    public function ping(): bool;

    public function close(): void;
}
