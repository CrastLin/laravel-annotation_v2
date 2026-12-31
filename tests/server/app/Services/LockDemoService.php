<?php

namespace App\Services;

use Crastlin\LaravelAnnotation\Extra\BaseService;

interface LockDemoService extends BaseService
{
    public function lockedProbe(int $ms = 600);

    public function throwWork(): array;

    public function orderCheck(string $name = '');

    public function checkCode(int $code);
}
