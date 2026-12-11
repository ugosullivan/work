<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when it carries the hub's bearer token
 * (HUB_API_TOKEN). With no token configured the API is switched off.
 */
class EnsureHubToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('site.hub_token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(401, 'Invalid hub token.');
        }

        return $next($request);
    }
}
