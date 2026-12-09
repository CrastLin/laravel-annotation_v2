<?php

namespace app\Support;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Value;

class PlainBean
{
    #[Value('app.name')]
    public string $appName;
}
