<?php

namespace App\Validate;

use Crastlin\LaravelAnnotation\Extra\Validate;

class MessageCheck extends Validate
{
    protected array $rules = [
        'username' => ['required', 'alpha_dash'],
        'message' => 'required|callback:checkSafeTags',
    ];

    protected array $attributes = [
        'username' => '用户名',
        'message' => '留言',
    ];

    protected function checkSafeTags(...$parameters): bool
    {
        return !str_contains((string) ($this->data['message'] ?? ''), '<script');
    }
}
