<?php

namespace app\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Annotation\Attributes\SyncLock;
use Crastlin\LaravelAnnotation\Annotation\Attributes\SyncLockByToken;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Group('lock')]
#[Controller]
class LockController extends BaseController
{
    #[SyncLock(expire: 5, suffix: '{input.id}')]
    #[GetMapping('slow')]
    public function slow()
    {
        sleep(2);
        return ['done' => true];
    }

    #[SyncLockByToken(expire: 5)]
    #[GetMapping('token')]
    public function tokenSlow()
    {
        sleep(2);
        return ['done' => true];
    }

    #[SyncLock(expire: 5)]
    #[GetMapping('fail')]
    public function fail()
    {
        throw new \RuntimeException('boom');
    }
}
