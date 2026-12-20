<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Annotation;

use Crastlin\LaravelAnnotation\Utils\Singleton\Releasable;
use Crastlin\LaravelAnnotation\Utils\Singleton\Store;
use Crastlin\LaravelAnnotation\Utils\Singleton\StoreFactory;

/**
 * @package Crastlin\Annotation
 * @author crastlin@163.com
 * @date 2026-12-12
 */
class Singleton implements Releasable
{

    /**
     * Customize and save the current work thread mode singleton object
     * used for stateless data isolation in the Octane pattern.
     * The backing store is selected at runtime: a process-scoped static store
     * for FPM / RoadRunner / FrankenPHP / blocking Swoole, or a coroutine-scoped
     * store for Swoole coroutine mode.
     * Warning: User-level state object. Do not use Singleton. It is recommended to use Context for storage
     */
    // 实例字段而非静态：避免任意 new Singleton($store) 进程级锁定 store、
    // 导致 Swoole 协程模式被强制使用 StaticStore（原 M7）。
    private ?Store $store = null;

    public function __construct(?Store $store = null)
    {
        if ($store !== null)
            $this->store = $store;
    }

    protected function store(): Store
    {
        // Resolve per call so a store chosen during CLI boot never leaks into
        // a later Swoole coroutine request. The stores keep their data in
        // static properties, so creating a light instance is cheap.
        return $this->store ?? StoreFactory::make();
    }

    /**
     * check data name when is exists
     * @param string $name
     * @return bool
     */
    function exists(string $name): bool
    {
        return $this->store()->exists($name);
    }

    /**
     * get context data by name
     * @param string $name
     * @return mixed
     */
    function get(string $name): mixed
    {
        return $this->store()->get($name);
    }

    /**
     * set context data by name
     * @param string $name
     * @param mixed $value
     * @return void
     */
    function set(string $name, mixed $value): void
    {
        $this->store()->set($name, $value);
    }

    /**
     * unset context data by name
     * @param string $name
     * @return void
     */
    function unset(string $name): void
    {
        $this->store()->unset($name);
    }

    /**
     * clear all context data
     * @return void
     */
    function clear(): void
    {
        $this->store()->clear();
    }

    /**
     * release resources borrowed by the current coroutine / request.
     * @return void
     */
    function release(): void
    {
        $this->store()->release();
    }
}
