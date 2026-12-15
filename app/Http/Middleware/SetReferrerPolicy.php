<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages send only the site's origin to other sites (the map tiles and the
 * video players), never the full address. Links to WhatsApp send nothing:
 * they carry rel="noopener noreferrer".
 */
class SetReferrerPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        return $response;
    }
}
