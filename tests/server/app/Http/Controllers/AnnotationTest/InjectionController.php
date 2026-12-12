<?php

namespace App\Http\Controllers\AnnotationTest;

use App\Services\AnnotationDemoService;
use App\Services\StatefulService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Env;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input\All;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input\Header;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PostMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Value;
use Crastlin\LaravelAnnotation\Extra\BaseController;
use Crastlin\LaravelAnnotation\Facades\Context;
use Crastlin\LaravelAnnotation\Facades\Injection;
use Crastlin\LaravelAnnotation\Utils\RedisClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Controller]
#[Group('inject', middleware: 'checker')]
class InjectionController extends BaseController
{
    #[Env('APP_ENV')]
    protected string $appEnv = '';

    #[Value('app.debug')]
    protected bool $debug = false;

    #[Inject('middleware.marker')]
    protected string $marker = '';

    #[Inject('header.token')]
    protected string $token = '';

    #[All]
    protected array $allInput = [];

    #[Autowired]
    protected AnnotationDemoService $demoService;

    #[GetMapping('props')]
    public function props(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'case' => 'props',
            'env' => $this->appEnv,
            'debug' => $this->debug,
            'marker' => $this->marker,
            'token' => $this->token,
            'allInput' => $this->allInput,
            'params' => $this->params,
        ]);
    }

    #[GetMapping('param-inject')]
    public function paramInject(#[Autowired] array $params, #[Inject('header.token')] string $token): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'param-inject', 'params' => $params, 'token' => $token]);
    }

    #[GetMapping('refresh')]
    public function refresh(Request $request): JsonResponse
    {
        $before = $this->token;
        Injection::bindAndRefresh($this, 'header.token', 'refreshed-token');

        return response()->json(['ok' => true, 'case' => 'refresh', 'before' => $before, 'after' => $this->token]);
    }

    #[GetMapping('proxy')]
    public function proxy(Request $request): JsonResponse
    {
        $result = $this->demoService->ping((string)$request->input('value', 'hello'));

        return response()->json(['ok' => true, 'case' => 'proxy', 'result' => $result]);
    }

    #[PostMapping('context')]
    public function context(Request $request): JsonResponse
    {
        $before = Context::exists('annotation.key') ? Context::get('annotation.key') : null;
        Context::set('annotation.key', $request->input('value', 'v'));
        $sameRequest = Context::request() === $request;

        return response()->json([
            'ok' => true,
            'case' => 'context',
            'before' => $before,
            'after' => Context::get('annotation.key'),
            'sameRequest' => $sameRequest,
        ]);
    }

    #[GetMapping('singleton')]
    public function singleton(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'singleton'] + StatefulService::singleton()->hit());
    }

    #[GetMapping('redis')]
    public function redis(): JsonResponse
    {
        $client = RedisClient::singleton()->getInstance();

        return response()->json([
            'ok' => true,
            'case' => 'redis',
            'ping' => $client->ping(),
            'object' => spl_object_id($client),
        ]);
    }

    #[GetMapping('header-attr')]
    public function headerAttr(#[Header('x-demo')] string $header): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'header-attr', 'header' => $header]);
    }
}
