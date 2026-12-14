<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Singleton;

/**
 * Process-scoped static store. Correct for PHP-FPM, RoadRunner and
 * FrankenPHP (one request at a time per worker / thread) and for Swoole
 * running in its blocking, non-coroutine mode.
 */
final class StaticStore implements Store
{
    private static array $items = [];

    public function exists(string $name): bool
    {
        return isset(self::$items[$name]);
    }

    public function get(string $name): mixed
    {
        return self::$items[$name] ?? null;
    }

    public function set(string $name, mixed $value): void
    {
        self::$items[$name] = $value;
    }

    public function unset(string $name): void
    {
        unset(self::$items[$name]);
    }

    public function clear(): void
    {
        self::$items = [];
    }

    public function release(): void
    {
        // Nothing to do: values live for the whole worker lifetime and are
        // intentionally reused across requests in this runtime model.
    }
}
