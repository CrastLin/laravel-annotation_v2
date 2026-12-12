<?php

namespace App\Services;

use Crastlin\LaravelAnnotation\Extra\BaseService;

interface AnnotationDemoService extends BaseService
{
    public function ping(string $value = ''): array;
}
