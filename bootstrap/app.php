<?php
// bootstrap/app.php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Database\QueryException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Your middleware 
        $middleware->alias([
            'auth' => \App\Http\Middleware\AuthenticateAPI::class,
            // Keep other aliases...
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Handle API exceptions with consistent JSON format
        $exceptions->render(function (Throwable $e, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                $statusCode = 500;
                $message = 'Internal server error';
                $errors = [];

                // Handle specific exceptions
                if ($e instanceof ValidationException) {
                    $statusCode = 422;
                    $message = 'Validation failed';
                    $errors = $e->errors();
                } 
                elseif ($e instanceof AuthenticationException) {
                    $statusCode = 401;
                    $message = 'Unauthenticated';
                }
                elseif ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                    $statusCode = 404;
                    $message = 'Resource not found';
                }
                elseif ($e instanceof QueryException) {
                    // Handle database exceptions
                    $errorCode = $e->getCode();
                    
                    if ($errorCode === '23000') { // Integrity constraint violation
                        $statusCode = 409; // Conflict
                        $message = 'Database constraint violation';
                        
                        // Extract duplicate entry information
                        if (str_contains($e->getMessage(), 'Duplicate entry')) {
                            if (str_contains($e->getMessage(), 'bank_details_account_no_unique')) {
                                $message = 'Bank account number already exists';
                                $errors = ['account_no' => ['This bank account number is already in use.']];
                            } elseif (str_contains($e->getMessage(), 'bank_details_IBAN_unique')) {
                                $message = 'IBAN already exists';
                                $errors = ['IBAN' => ['This IBAN is already in use.']];
                            }
                        }
                    } else {
                        $message = 'Database error occurred';
                    }
                }
                elseif (method_exists($e, 'getStatusCode')) {
                    $statusCode = $e->getStatusCode();
                    $message = $e->getMessage() ?: 'Error occurred';
                }
                else {
                    // Show detailed message only in debug mode
                    $message = config('app.debug') ? $e->getMessage() : 'Internal server error';
                }

                // Return your consistent API response
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'data' => null,
                    'errors' => $errors
                ], $statusCode);
            }
        });
    })->create();
?>