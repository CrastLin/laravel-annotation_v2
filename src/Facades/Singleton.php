<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @package Inject
 * @mixin \Crastlin\LaravelAnnotation\Annotation\Singleton
 * @method static bool exists(string $name)
 * @method static void set(string $name, mixed $value)
 * @method static mixed get(string $name)
 * @method static void unset(string $name)
 * @method static void clear()
 * @method static void release()
 */
class Singleton extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor()
    {
        return 'crastlin.annotation.singleton';
    }
}
