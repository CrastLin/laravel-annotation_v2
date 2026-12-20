<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Singleton;

/**
 * Process-scoped static store.
 *
 * PHP-FPM resets class statics at the end of every request, so values here are
 * effectively request-scoped there. In long-lived runtimes (RoadRunner,
 * FrankenPHP, blocking Swoole) the worker process — and therefore these static
 * values — persists across requests. This store is intended for runtime
 * caches such as the RedisClient singleton; it is NOT request-isolated user
 * state. Use the Context facade for per-request data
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
