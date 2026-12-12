<?php

namespace App\Services\Impl;

use App\Services\AnnotationDemoService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Service;
use Crastlin\LaravelAnnotation\Extra\BaseImplement;
use Crastlin\LaravelAnnotation\Extra\ResponseCode;

#[Service]
class AnnotationDemo extends BaseImplement implements AnnotationDemoService
{
    #[Inject('middleware.marker')]
    protected string $marker = '';

    public function ping(string $value = ''): array
    {
        $this->resCode = ResponseCode::SUCCESS;
        $this->result = ['value' => $value, 'marker' => $this->marker, 'instance' => spl_object_id($this)];

        return $this->result;
    }
}
