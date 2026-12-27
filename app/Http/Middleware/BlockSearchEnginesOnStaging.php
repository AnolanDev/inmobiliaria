<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staging subdomain is never indexed: every response of the application
 * says so, besides the password protection and robots.txt. Static files get
 * the same header from the staging .htaccess block (docs/despliegue.md).
 * Global, so it also covers errors, redirects and the stateless routes.
 */
class BlockSearchEnginesOnStaging
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (app()->environment('staging')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
