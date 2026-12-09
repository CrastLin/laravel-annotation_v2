<?php

namespace app\Http\Controllers\Portal;

use app\Support\PlainBean;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Extra\BaseController;

#[Group('direct')]
#[Controller]
class DirectController extends BaseController
{
    #[Autowired]
    protected PlainBean $plain;

    #[GetMapping('bean')]
    public function bean()
    {
        return ['name' => $this->plain->appName];
    }
}
