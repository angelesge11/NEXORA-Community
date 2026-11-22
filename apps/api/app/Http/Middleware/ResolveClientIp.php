<?php

namespace App\Http\Middleware;

use App\Support\ClientIp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sets REMOTE_ADDR to the resolved client IP so $request->ip() (used by rate limiting and logs) is trustworthy. */
class ResolveClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = ClientIp::resolve(
            $request->server->get('REMOTE_ADDR'),
            $request->headers->get('X-Forwarded-For'),
            (int) config('ratelimits.proxy_hops', 0),
        );

        if ($ip) {
            $request->server->set('REMOTE_ADDR', $ip);
        }

        return $next($request);
    }
}
