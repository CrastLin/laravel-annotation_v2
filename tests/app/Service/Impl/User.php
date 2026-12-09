<?php

namespace App\Service\Impl;

use App\Service\UserService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Service;
use Crastlin\LaravelAnnotation\Utils\Traits\InvokeTrait;

#[Service]
class User implements UserService
{
    use InvokeTrait;

    #[Inject('api.token')]
    protected string $token;

    public function name(): string
    {
        return 'user:' . $this->token;
    }

    public function add(int $a, int $b): int
    {
        return $a + $b;
    }
}
