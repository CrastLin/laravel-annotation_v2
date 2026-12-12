<?php

namespace App\Http\Controllers\AnnotationTest;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PostMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\SyncLock;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Between;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Extra\BaseController;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Controller]
#[Group('intercept', middleware: 'checker')]
class InterceptorController extends BaseController
{
    #[PostMapping('validate')]
    #[Validation(field: 'message', rule: 'required', attribute: '留言', message: ':attribute不能为空')]
    public function validateField(Request $request): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'validate', 'message' => $request->input('message')]);
    }

    #[PostMapping('validate-batch')]
    #[Validation(rules: [
        'username' => ['required', 'alpha_dash'],
        'message' => ['required'],
    ], messages: [
        'username.required' => '用户名不能为空',
        'message.required' => '留言不能为空',
    ], attributes: [
        'username' => '用户名',
        'message' => '留言',
    ])]
    public function validateBatch(Request $request): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'validate-batch']);
    }

    #[PostMapping('validate-class')]
    #[Validation(class: \App\Validate\MessageCheck::class)]
    public function validateClass(Request $request): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'validate-class']);
    }

    #[PostMapping('validate-attr')]
    #[Required('username', attribute: '用户名')]
    public function validateAttr(Request $request): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'validate-attr']);
    }

    #[GetMapping('param/{id}')]
    public function param(#[Between(ruleValue: '1,2')] int $id): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'param', 'id' => $id]);
    }

    #[PostMapping('lock')]
    #[SyncLock(name: 'annotation_lock', expire: 6, suffix: '{post.id}', msg: 'BUSY')]
    public function lock(Request $request): JsonResponse
    {
        usleep(700000);

        return response()->json(['ok' => true, 'case' => 'lock', 'id' => $request->input('id')]);
    }

    #[PostMapping('lock-token')]
    #[SyncLock(name: 'annotation_lock_token', expire: 6, suffix: '{header.token}', msg: 'TOKEN_BUSY')]
    public function lockByToken(): JsonResponse
    {
        usleep(700000);

        return response()->json(['ok' => true, 'case' => 'lock-token']);
    }

    #[PostMapping('lock-once')]
    #[SyncLock(name: 'annotation_lock_once', expire: 120, once: true, msg: 'ONCE_BUSY')]
    public function lockOnce(): JsonResponse
    {
        return response()->json(['ok' => true, 'case' => 'lock-once']);
    }

    #[PostMapping('lock-custom')]
    #[SyncLock(name: 'annotation_lock_custom', expire: 60, msg: 'CUSTOM_BUSY', response: ['code' => 418, 'msg' => 'custom message'])]
    public function lockCustom(): JsonResponse
    {
        usleep(700000);

        return response()->json(['ok' => true, 'case' => 'lock-custom']);
    }

    #[PostMapping('lock-race')]
    #[SyncLock(name: 'annotation_lock_race', expire: 1, msg: 'RACE_BUSY')]
    public function lockRace(): JsonResponse
    {
        sleep(2);

        return response()->json(['ok' => true, 'case' => 'lock-race']);
    }
}
