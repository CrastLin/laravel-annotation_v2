<?php

namespace App\Validate;

use Crastlin\LaravelAnnotation\Extra\Validate;

class MessageCheck extends Validate
{
    protected array $rules = [
        'message' => 'required|callback:checkSafeTags',
    ];

    protected array $attributes = [
        'message' => '留言',
    ];

    protected function checkSafeTags(): bool
    {
        return !str_contains((string)($this->data['message'] ?? ''), '<script');
    }
}
