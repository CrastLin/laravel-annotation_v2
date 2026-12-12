<?php

namespace App\Services;

use Crastlin\LaravelAnnotation\Utils\Traits\SingletonTrait;

class StatefulService
{
    use SingletonTrait;

    public string $instanceId;

    private int $hits = 0;

    public function __construct()
    {
        $this->instanceId = uniqid('svc_', true);
    }

    public function hit(): array
    {
        return [
            'instance' => $this->instanceId,
            'hits' => ++$this->hits,
        ];
    }
}
