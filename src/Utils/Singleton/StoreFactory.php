<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Singleton;

use Crastlin\LaravelAnnotation\Utils\Runtime;

final class StoreFactory
{
    public static function make(): Store
    {
        return Runtime::inSwooleCoroutine() ? new CoroutineStore() : new StaticStore();
    }
}
