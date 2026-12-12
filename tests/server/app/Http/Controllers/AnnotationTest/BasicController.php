<?php

namespace App\Http\Controllers\AnnotationTest;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\AnyMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\DeleteMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\OptionsMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PatchMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PostMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PutMapping;
use Crastlin\LaravelAnnotation\Enum\Method;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as LaravelController;

#[Controller]
#[Group('basic')]
class BasicController extends LaravelController
{
    #[GetMapping('ping')]
    public function ping(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'ping', 'path' => request()->path()]);
    }

    #[PostMapping('echo')]
    public function echo(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'case' => 'echo',
            'method' => $request->getMethod(),
            'input' => $request->all(),
        ]);
    }

    #[PutMapping('put')]
    public function put(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'put']);
    }

    #[PatchMapping('patch')]
    public function patch(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'patch']);
    }

    #[DeleteMapping('delete')]
    public function delete(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'delete']);
    }

    #[OptionsMapping('options')]
    public function options(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'options']);
    }

    #[AnyMapping('any')]
    public function any(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'any', 'method' => request()->getMethod()]);
    }

    #[Route('where/{id}', method: Method::GET, where: ['id' => '[0-9]+'])]
    public function where(string $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'where', 'id' => $id]);
    }

    #[Route('multi/{id}', method: Method::GET, methods: [Method::GET, Method::POST])]
    public function multi(string $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'multi', 'id' => $id]);
    }

    #[GetMapping('method-group')]
    #[Group('method-scope')]
    public function methodGroup(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'method-group']);
    }

    #[GetMapping('with-middleware')]
    public function withMiddleware(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'with-middleware']);
    }

    #[GetMapping('route-name')]
    public function routeName(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'route-name', 'name' => request()->route()?->getName()]);
    }
}
