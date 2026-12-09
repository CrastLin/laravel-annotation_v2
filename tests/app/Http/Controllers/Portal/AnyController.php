<?php

namespace App\Http\Controllers\Portal;

use App\Service\AnyService;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Group('any')]
#[Controller]
class AnyController extends BaseController
{
    #[Autowired]
    protected AnyService $anyService;

    #[GetMapping('raw')]
    public function raw()
    {
        return ['raw' => $this->anyService->raw()];
    }
}
