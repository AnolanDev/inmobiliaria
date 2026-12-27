<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The hosting's LiteSpeed page cache (lscache) never keeps a response of the
 * application: every page carries a session and a CSRF token (the visit
 * request form too), and a cached copy would hand one visitor's session or
 * token to others. Its "private" cache keeps copies even when Laravel answers
 * "private", so the header is explicit. public/.htaccess says the same as a
 * second barrier. Global, so it also covers errors and redirects.
 */
class DisableLiteSpeedCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-LiteSpeed-Cache-Control', 'no-cache');

        return $response;
    }
}
