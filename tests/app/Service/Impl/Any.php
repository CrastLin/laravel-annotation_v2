<?php

namespace App\Service\Impl;

use App\Service\AnyService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Service;
use Crastlin\LaravelAnnotation\Utils\Traits\InvokeTrait;

#[Service]
class Any implements AnyService
{
    use InvokeTrait;

    public function raw(): mixed
    {
        return 'any';
    }
}
