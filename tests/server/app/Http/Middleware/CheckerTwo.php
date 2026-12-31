<?php

namespace App\Http\Middleware;

use Closure;
use Crastlin\LaravelAnnotation\Facades\Injection;
use Illuminate\Http\Request;

class CheckerTwo
{
    public function handle(Request $request, Closure $next)
    {
        Injection::bind('middleware.marker.two', 'checker-two-passed');
        $response = $next($request);
        $response->headers->set('X-Checker-Two', 'yes');

        return $response;
    }
}
