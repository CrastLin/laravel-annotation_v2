<?php

namespace App\Http\Controllers\Portal;

use App\Http\Middleware\TokenCheck;
use App\Service\UserService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Env;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Input;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Between;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\PostMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Value;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Group('di', middleware: TokenCheck::class)]
#[Controller]
class DiController extends BaseController
{
    #[Value('missing.key')]
    protected string $missing;

    #[Value('app.name')]
    protected string $appName;

    #[Env('APP_ENV')]
    protected string $envName;

    #[Inject('header.token')]
    protected string $token;

    #[Input('name')]
    protected string $inputName;

    #[Autowired]
    protected UserService $userService;

    #[GetMapping('props')]
    public function props()
    {
        return [
            'app' => $this->appName,
            'env' => $this->envName,
            'token' => $this->token,
            'name' => $this->inputName,
            'params' => $this->params,
            'service' => $this->userService->name(),
            'sum' => $this->userService->add(1, 2),
        ];
    }

    #[GetMapping('missing')]
    public function missing()
    {
        return ['missing' => $this->missing];
    }

    #[GetMapping('who')]
    public function who(#[Inject('header.token')] string $token = '')
    {
        return ['token' => $token];
    }

    #[GetMapping('who-required')]
    public function whoRequired(#[Inject('header.token')] string $token)
    {
        return ['token' => $token];
    }

    #[GetMapping('service')]
    public function service(#[Autowired] ?UserService $service = null)
    {
        return ['name' => $service?->name()];
    }

    #[GetMapping('param/{id}')]
    public function param(#[Between(ruleValue: '1,2')] int $id)
    {
        return ['id' => $id];
    }
}
