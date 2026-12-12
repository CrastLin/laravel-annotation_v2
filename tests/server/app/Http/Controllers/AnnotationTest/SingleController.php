<?php

namespace App\Http\Controllers\AnnotationTest;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as LaravelController;

#[Controller]
#[GetMapping('single')]
class SingleController extends LaravelController
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'single']);
    }
}
