<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Utils\Sync;

use Crastlin\LaravelAnnotation\Utils\Redis\RedisConnection;
use Crastlin\LaravelAnnotation\Utils\RedisClient;
use Crastlin\LaravelAnnotation\Utils\Traits\RedisClientTrait;
use \Throwable;

class Redis extends SyncBase
{
    use RedisClientTrait;

    protected string $director = ':';

    protected ?string $lockToken = null;

    public function __construct(string $name, string $prefix = '', array $options = [])
    {
        parent::__construct($name, $prefix, $options);
    }

    /**
     * 每次操作动态获取当前连接，避免 RedisClient::reconnect() 后仍持有失效的旧连接（原 M5）。
     */
    protected function connection(): RedisConnection
    {
        $select = $this->options['select'] ?? null;
        return RedisClient::singleton($select, $this->options)->getInstance();
    }

    /**
     * get a lock
     * @param int $expire
     * @return bool
     * @throws Throwable
     */
    function lock(int $expire = 60): bool
    {

        $this->lockToken = uniqid('lock_', true);
        $state = $this->connection()->set($this->mk($this->lockName), $this->lockToken, ['nx', 'ex' => $expire]);
        return !empty($state);
    }


    /**
     * get lock status
     * @return bool
     * @throws Throwable
     */
    function status(): bool
    {
        if (is_null($this->lockToken))
            return false;
        $state = $this->connection()->get($this->mk($this->lockName));
        return !empty($state) && $state === $this->lockToken;
    }

    /**
     * unlock
     * @return bool
     * @throws Throwable
     */
    function unlock(): bool
    {
        if (is_null($this->lockToken))
            return false;
        $script = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end";
        $result = $this->connection()->eval($script, [$this->mk($this->lockName), $this->lockToken], 1);
        $this->lockToken = null;
        return !empty($result);
    }


}
