<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LoadAuthenticatedFamily
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->user()?->loadMissing('family');

        return $next($request);
    }
}
