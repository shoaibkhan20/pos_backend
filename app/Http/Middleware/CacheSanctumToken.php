<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

class CacheSanctumToken
{
    public function handle($request, Closure $next)
    {
        $token = $request->bearerToken();
        if (!$token) {
            return $next($request);
        }
        $cacheKey = 'sanctum_token_' . sha1($token);
        // Cached token hit: near-zero latency
        if ($cached = Cache::get($cacheKey)) {
            $request->setUserResolver(function () use ($cached) {
                return $cached->tokenable;
            });
            return $next($request);
        }

        // DB lookup (one-time per hour)
        $tokenModel = PersonalAccessToken::findToken($token);

        if ($tokenModel) {
            Cache::put($cacheKey, $tokenModel, 3600);
            $request->setUserResolver(function () use ($tokenModel) {
                return $tokenModel->tokenable;
            });
        }

        return $next($request);
    }
}
