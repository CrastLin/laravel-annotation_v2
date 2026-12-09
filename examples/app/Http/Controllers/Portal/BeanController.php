<?php

namespace app\Http\Controllers\Portal;

use app\Support\PlainBean;
use app\Support\SetterBean;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\GetMapping;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\Group;
use Crastlin\LaravelAnnotation\Extra\BaseController;
use Crastlin\LaravelAnnotation\Facades\Injection;

#[Group('bean')]
#[Controller]
class BeanController extends BaseController
{
    #[GetMapping('plain')]
    public function plain()
    {
        $bean = new PlainBean();
        Injection::injectWithObject($bean);
        return ['name' => $bean->appName];
    }

    #[GetMapping('setter')]
    public function setter()
    {
        $bean = new SetterBean();
        Injection::injectWithObject($bean);
        return ['value' => $bean->value];
    }
}
