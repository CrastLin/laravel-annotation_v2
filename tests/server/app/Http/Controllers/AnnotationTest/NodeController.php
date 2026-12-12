<?php

namespace App\Http\Controllers\AnnotationTest;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Node;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Tree;
use Crastlin\LaravelAnnotation\Enum\NodeCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as LaravelController;

#[Controller]
#[Tree('测试菜单', icon: 'fa-test', sort: 1)]
class NodeController extends LaravelController
{
    #[GetMapping('node/index')]
    #[Node('节点首页', isMenuNode: true)]
    public function index(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'node.index']);
    }

    #[GetMapping('node/detail')]
    #[Node('节点详情', parent: 'index', code: NodeCode::QUERY, remark: '详情节点')]
    public function detail(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'node.detail']);
    }

    #[GetMapping('node/ignored')]
    #[Node('忽略节点', ignore: true)]
    public function ignored(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'node.ignored']);
    }

    #[GetMapping('node/plain')]
    public function plain(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'node.plain']);
    }
}
