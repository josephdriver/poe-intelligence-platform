<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class OwnerAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $hash = config('market.owner_hash');
        if (! $hash && ! app()->isProduction()) {
            return $next($request);
        }
        if (! is_string($hash) || $request->getUser() !== 'owner' || ! password_verify((string) $request->getPassword(), $hash)) {
            return response('Owner credentials required.', 401, ['WWW-Authenticate' => 'Basic realm="Exchange Observatory"', 'Cache-Control' => 'no-store']);
        }

        return $next($request);
    }
}
