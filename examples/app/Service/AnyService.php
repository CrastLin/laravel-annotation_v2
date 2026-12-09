<?php

namespace app\Service;

use Crastlin\LaravelAnnotation\Extra\BaseService;

interface AnyService extends BaseService
{
    public function raw(): mixed;
}
