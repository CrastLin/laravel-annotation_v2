<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Annotation\Attributes\Route;

/**
 * Register the annotated controller method as the module fallback route.
 *
 * Only the first #[Fallback] found in a module wins; the action is emitted at
 * the top level of the generated module file (outside every controller group),
 * so it also handles requests that match no controller path.
 *
 * @example #[Fallback]
 * @example #[Fallback(name: 'fallback')]
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
class Fallback
{

    /**
     * @param string|null $name Optional route name for the fallback route
     */
    public function __construct(public ?string $name = null)
    {
    }

}
