<?php

namespace App\Http\Controllers\Portal;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Controller;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Route\ResourceMapping;
use Illuminate\Routing\Controller as BaseController;

#[ResourceMapping('articles')]
#[Controller]
class ArticleController extends BaseController
{
    public function index()
    {
        return ['resource' => 'index'];
    }

    public function show(int $id)
    {
        return ['resource' => 'show', 'id' => $id];
    }

    public function store()
    {
        return ['resource' => 'store'];
    }
}
