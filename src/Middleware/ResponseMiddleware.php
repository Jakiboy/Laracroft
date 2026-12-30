<?php

namespace Laracroft\Middleware;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use \Closure;

class ResponseMiddleware
{
    /**
     * @inheritdoc
     */
    public function handle(Request $request, Closure $next) : Response
    {
        $request->headers->set('Accept', 'application/json');

        $response = $next($request);

        if ( !$response->headers->has('X-Content-Type-Options') ) {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }

        return $response;
    }
}
