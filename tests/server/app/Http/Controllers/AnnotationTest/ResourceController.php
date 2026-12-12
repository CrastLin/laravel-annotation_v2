<?php

namespace App\Http\Controllers\AnnotationTest;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\ResourceMapping;
use Crastlin\LaravelAnnotation\Extra\ResourceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as LaravelController;

#[Controller]
#[ResourceMapping('res')]
class ResourceController extends LaravelController implements ResourceInterface
{
    public function index(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'resource.index']);
    }

    public function create(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'resource.create']);
    }

    public function store(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'resource.store']);
    }

    public function show(int|string $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'resource.show', 'id' => $id]);
    }

    public function edit(int|string $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'resource.edit', 'id' => $id]);
    }

    public function update(int|string $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'resource.update', 'id' => $id]);
    }

    public function destroy(int|string $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'resource.destroy', 'id' => $id]);
    }
}
