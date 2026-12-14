<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Singleton;

/**
 * Values stored in a coroutine-scoped store may need explicit cleanup when
 * the coroutine (or request) ends, e.g. returning a borrowed Redis connection
 * to its pool.
 */
interface Releasable
{
    public function release(): void;
}
