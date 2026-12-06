<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResearchAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $digest = config('market.review_token_hash');
        $token = $request->bearerToken();
        abort_unless($token && is_string($digest) && hash_equals($digest, hash('sha256', $token)), 401);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
