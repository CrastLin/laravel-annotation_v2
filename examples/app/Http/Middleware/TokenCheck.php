<?php

namespace app\Http\Middleware;

use Closure;
use Crastlin\LaravelAnnotation\Facades\Injection;
use Illuminate\Http\Request;

class TokenCheck
{
    public function handle(Request $request, Closure $next)
    {
        Injection::bind('params', $request->all());
        Injection::bind('header.token', $request->header('token', 'no-token'));
        Injection::bind('model.user', (object) ['id' => 7, 'name' => 'demo']);

        return $next($request);
    }
}
