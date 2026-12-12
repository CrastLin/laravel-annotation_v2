<?php

namespace App\Http\Middleware;

use Closure;
use Crastlin\LaravelAnnotation\Facades\Injection;
use Illuminate\Http\Request;

class Checker
{
    public function handle(Request $request, Closure $next)
    {
        Injection::bind('middleware.marker', 'checker-passed');
        Injection::bind('header.token', (string)$request->header('token', ''));
        Injection::bind('header.x-demo', (string)$request->header('x-demo', ''));
        $response = $next($request);
        $response->headers->set('X-Checker', 'yes');

        return $response;
    }
}
