<?php

namespace app\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PostMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\RouteWhereNumeric;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Regex;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Illuminate\Routing\Controller as BaseController;

#[Group('api')]
#[Controller]
class IndexController extends BaseController
{
    #[GetMapping('ping')]
    public function ping()
    {
        return ['ok' => true, 'action' => 'ping'];
    }

    #[PostMapping('submit')]
    #[Validation(field: 'message', rule: 'required', attribute: '留言', message: ':attribute不能为空')]
    public function submit()
    {
        return ['ok' => true, 'action' => 'submit'];
    }

    #[PostMapping('multi')]
    #[Validation(rules: [
        'username' => ['required', 'alpha_dash'],
        'message' => ['required'],
    ], messages: [
        'username.required' => ':attribute不能为空',
        'username.alpha_dash' => ':attribute只能是大小写字母、数字或下划线',
        'message.required' => ':attribute不能为空',
    ], attributes: [
        'username' => '用户名',
        'message' => '留言',
    ])]
    public function multi()
    {
        return ['ok' => true, 'action' => 'multi'];
    }

    #[Required('username', attribute: '用户名')]
    #[Regex('username', ruleValue: '~^\w+$~', attribute: '用户名')]
    #[PostMapping('indep')]
    public function indep()
    {
        return ['ok' => true, 'action' => 'indep'];
    }

    #[Validation(class: \app\Validate\MessageCheck::class)]
    #[PostMapping('custom')]
    public function custom()
    {
        return ['ok' => true, 'action' => 'custom'];
    }

    #[RouteWhereNumeric('number/{id}', keys: 'id', method: \Crastlin\LaravelAnnotation\Enum\Method::GET)]
    public function number(int $id)
    {
        return ['number' => $id];
    }

    #[GetMapping('item/{id}')]
    public function item(int $id)
    {
        return ['ok' => true, 'id' => $id];
    }
}
