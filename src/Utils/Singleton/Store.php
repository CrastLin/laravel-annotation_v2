<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Singleton;

interface Store
{
    public function exists(string $name): bool;

    public function get(string $name): mixed;

    public function set(string $name, mixed $value): void;

    public function unset(string $name): void;

    public function clear(): void;

    /**
     * Called when a coroutine / request ends so borrowed resources can be
     * released. Implementations for non-coroutine runtimes may be no-ops.
     */
    public function release(): void;
}
