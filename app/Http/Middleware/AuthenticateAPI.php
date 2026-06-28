<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;

class AuthenticateAPI extends Middleware
{
    /**
     * Handle an incoming request.
     */
    public function handle($request, Closure $next, ...$guards)
    {
        try {
            $this->authenticate($request, $guards);
        } catch (AuthenticationException $e) {
            // Always return JSON response for API requests
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. Please log in.',
                    'data' => null,
                    'errors' => [
                        'token' => ['Valid authentication token is required']
                    ]
                ], 401);
            }
            
            // Fallback for non-API requests (though unlikely in your case)
            throw $e;
        }

        return $next($request);
    }

    /**
     * Handle an unauthenticated user.
     * Override to prevent redirects for API requests
     */
    protected function redirectTo($request)
    {
        // Since you're only building APIs, you can return null
        // or throw a consistent JSON response
        if (!$request->expectsJson()) {
            return null;
        }
    }
}