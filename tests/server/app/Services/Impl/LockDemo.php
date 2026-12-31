<?php

namespace App\Services\Impl;

use App\Services\LockDemoService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Service;
use Crastlin\LaravelAnnotation\Annotation\Attributes\SyncLock;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\In;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Validation\Required;
use Crastlin\LaravelAnnotation\Extra\BaseImplement;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;
use Crastlin\LaravelAnnotation\Utils\RedisClient;

#[Service]
class LockDemo extends BaseImplement implements LockDemoService
{
    public const WORK_KEY = 'sync_lock:svc_lock_nosuffix';
    public const THROW_KEY = 'sync_lock:svc_lock_throw';
    public const ORDER_KEY = 'sync_lock:svc_lock_order';

    #[SyncLock(name: 'svc_lock_nosuffix', expire: 15, msg: 'NOSUFFIX_BUSY')]
    public function lockedProbe(int $ms = 600)
    {
        $client = RedisClient::singleton()->getInstance();
        $valueDuring = $client->get(self::WORK_KEY);
        usleep(max(0, $ms) * 1000);

        $this->resCode = ResponseCode::SUCCESS;
        $this->result = [
            'ms' => $ms,
            'lockValueDuring' => is_string($valueDuring) ? $valueDuring : '',
            'lockExistsDuring' => $valueDuring !== false && $valueDuring !== null && $valueDuring !== '',
        ];
        return $this->result;
    }

    #[SyncLock(name: 'svc_lock_throw', expire: 30, msg: 'THROW_BUSY')]
    public function throwWork(): array
    {
        usleep(100000);
        throw new \RuntimeException('intentional-service-boom');
    }

    #[SyncLock(name: 'svc_lock_order', expire: 30, msg: 'ORDER_LOCKED')]
    public function orderCheck(#[Required(message: 'ORDER_PARAM_INVALID')] string $name = '')
    {
        $this->resCode = ResponseCode::SUCCESS;
        $this->result = ['name' => $name, 'executed' => true];
        return $this->result;
    }

    #[In(field: 'code', ruleValue: '1,2', attribute: 'code', message: 'code只能为1或2')]
    public function checkCode(int $code)
    {
        $this->resCode = ResponseCode::SUCCESS;
        $this->result = ['code' => $code];
        return $this->result;
    }
}
