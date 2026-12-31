<?php

namespace App\Http\Controllers\AnnotationTest;

use App\Services\AnnotationDemoService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input\Header;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PostMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Between;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Integer;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\IsArray;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Size;
use Crastlin\LaravelAnnotation\Extra\BaseController;
use Illuminate\Http\JsonResponse;

/**
 * Fixture demonstrating the NON-INVASIVE design: dependency injection and parameter
 * validation are opt-in by extending Extra\BaseController (plain controllers keep pure
 * Laravel-native behavior). Interface parameters should be declared nullable (or with
 * a default) so Laravel route resolution splices null and #[Autowired] injects the
 * implementation proxy inside the BaseController lifecycle.
 */
#[Controller]
#[Group('plain')]
class PlainAuditController extends BaseController
{
    #[PostMapping('param')]
    public function param(
        #[Integer(attribute: '年龄', message: '年龄必须为整数')] #[Between(ruleValue: '1,5', attribute: '年龄', message: '年龄必须在1到5之间')] int $age,
        #[Required(message: '标签必填')] string $tag = ''
    ): JsonResponse {
        return response()->json(['ok' => true, 'case' => 'plain.param', 'age' => $age, 'tag' => $tag]);
    }

    #[PostMapping('array-param')]
    public function arrayParam(
        #[IsArray] #[Size(ruleValue: '2', attribute: '标签')] array $tags
    ): JsonResponse {
        return response()->json(['ok' => true, 'case' => 'plain.array', 'count' => count($tags), 'tags' => $tags]);
    }

    #[GetMapping('route/{id}')]
    #[Between(field: 'id', ruleValue: '1,2', attribute: '路由ID', message: '路由ID长度必须在1到2位之间')]
    public function routeParam(int $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'plain.route', 'id' => $id]);
    }

    #[GetMapping('param-inject')]
    public function paramInject(
        #[Autowired] ?AnnotationDemoService $svc = null,
        #[Header('x-trace')] string $trace = ''
    ): JsonResponse {
        return response()->json([
            'ok' => true,
            'case' => 'plain.inject',
            'value' => $svc->ping('param-svc'),
            'trace' => $trace,
        ]);
    }
}
