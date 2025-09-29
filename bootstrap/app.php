<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Middleware configuration
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Global JSON exception handler
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return handleApiException($e);
            }
            
            return null;
        });
    })->create();

/**
 * Handle API exceptions and return clean JSON response
 */
function handleApiException(Throwable $e)
{
    $statusCode = 500;
    $message = 'Internal Server Error';
    $errors = null;

    // Determine status code and message based on exception type
    if ($e instanceof ValidationException) {
        $statusCode = 422;
        $message = 'Validation failed';
        $errors = $e->errors();
    } elseif ($e instanceof AuthenticationException) {
        $statusCode = 401;
        $message = 'Unauthenticated';
    } elseif ($e instanceof NotFoundHttpException) {
        $statusCode = 404;
        $message = 'Resource not found';
    } elseif ($e instanceof MethodNotAllowedHttpException) {
        $statusCode = 405;
        $message = 'Method not allowed';
    } elseif ($e instanceof QueryException) {
        $statusCode = 500;
        $message = 'Database error occurred';
        
        if (str_contains($e->getMessage(), 'Duplicate entry')) {
            $statusCode = 409;
            $message = 'Duplicate entry found';
        }
    } elseif ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
        $statusCode = 404;
        $message = 'Resource not found';
    } elseif ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
        $statusCode = $e->getStatusCode();
        $message = $e->getMessage() ?: 'HTTP error';
    }

    // Clean response without debug information
    $response = [
        'success' => false,
        'message' => $message,
        'data' => null,
        'error' => [
            'code' => $statusCode,
            'message' => $message,
        ]
    ];

    // Add validation errors if available
    if ($errors) {
        $response['error']['details'] = $errors;
    }

    return response()->json($response, $statusCode);
}