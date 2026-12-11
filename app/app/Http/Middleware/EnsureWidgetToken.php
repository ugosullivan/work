<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when it carries the widget's bearer token
 * (WIDGET_API_TOKEN). With no token configured the widget API is switched off.
 */
class EnsureWidgetToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('site.widget_token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(401, 'Invalid widget token.');
        }

        return $next($request);
    }
}
