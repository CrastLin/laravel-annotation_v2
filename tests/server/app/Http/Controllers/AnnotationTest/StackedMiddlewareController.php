<?php

namespace App\Http\Controllers\AnnotationTest;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Middleware;
use Crastlin\LaravelAnnotation\Facades\Injection;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as LaravelController;

#[Controller]
#[Group('stack', middleware: 'checker')]
#[Middleware('checker-two')]
class StackedMiddlewareController extends LaravelController
{
    #[GetMapping('both')]
    #[Middleware('checker')]
    #[Middleware('checker-two')]
    public function both(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'case' => 'stack.both',
            'marker1' => Injection::take('middleware.marker'),
            'marker2' => Injection::take('middleware.marker.two'),
        ]);
    }

    #[GetMapping('group-merge')]
    #[Group('', middleware: 'checker-two')]
    public function groupMerge(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'case' => 'stack.group-merge',
            'marker1' => Injection::take('middleware.marker'),
            'marker2' => Injection::take('middleware.marker.two'),
        ]);
    }
}
