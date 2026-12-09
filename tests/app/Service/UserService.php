<?php

namespace App\Service;

use Crastlin\LaravelAnnotation\Extra\BaseService;

interface UserService extends BaseService
{
    public function name(): string;

    public function add(int $a, int $b): int;
}
