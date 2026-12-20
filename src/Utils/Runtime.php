<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils;

/**
 * Runtime detector for the active Octane / PHP server mode.
 *
 * Detection is capability based so that an installation only carrying
 * phpredis (FPM, RoadRunner, FrankenPHP, blocking Swoole) keeps the exact
 * behaviour it had before this abstraction was introduced.
 */
final class Runtime
{
    public static function server(): string
    {
        // FrankenPHP is identified by its SAPI and never reaches this branch
        // through Octane; short-circuit so the value is always accurate.
        if (PHP_SAPI === 'frankenphp') {
            return 'frankenphp';
        }
        $server = function_exists('config') ? config('octane.server') : null;
        if (!is_string($server) || $server === '') {
            $env = getenv('OCTANE_SERVER');
            $server = $env === false ? '' : $env;
        }
        return strtolower($server);
    }

    public static function isSwooleLoaded(): bool
    {
        // 兼容 OpenSwoole（扩展名为 openswoole，但仍提供 Swoole\Coroutine 命名空间），
        // 否则协程模式被误判为阻塞模式、隔离失效（原 H8）。
        return (extension_loaded('swoole') || extension_loaded('openswoole'))
            && class_exists(\Swoole\Coroutine::class);
    }

    public static function coroutineId(): int
    {
        return self::isSwooleLoaded() ? (int)\Swoole\Coroutine::getCid() : -1;
    }

    public static function inSwooleCoroutine(): bool
    {
        return self::coroutineId() > 0;
    }

    public static function isFrankenPHP(): bool
    {
        return PHP_SAPI === 'frankenphp' || self::server() === 'frankenphp';
    }
}
