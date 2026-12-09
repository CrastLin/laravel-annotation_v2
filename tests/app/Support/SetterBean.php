<?php

namespace App\Support;

use Crastlin\LaravelAnnotation\Annotation\Attributes\Autowired;
use Crastlin\LaravelAnnotation\Annotation\Attributes\Inject;

class SetterBean
{
    public string $value = '';

    #[Autowired]
    public function setValue(#[Inject('header.token')] string $value = ''): void
    {
        $this->value = $value;
    }
}
