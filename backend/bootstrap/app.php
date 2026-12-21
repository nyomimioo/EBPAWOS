<?php

use App\Http\Middleware\EnsureSelectedRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))

    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        //api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'selected.role' => EnsureSelectedRole::class,
        ]);
        $middleware->appendToGroup('web', \App\Http\Middleware\SetSystemMessageLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (
                $request->expectsJson()
                || $exception instanceof AuthenticationException
                || $exception instanceof ValidationException
                || $exception instanceof HttpResponseException
            ) {
                return null;
            }

            $status = $exception instanceof AuthorizationException
                ? 403
                : ($exception instanceof HttpExceptionInterface
                    ? $exception->getStatusCode()
                    : 500);

            [$title, $message] = match ($status) {
                403 => [
                    'You do not have access to this page',
                    'Your account may not have permission to view this content. Contact your administrator if you think this is a mistake.',
                ],
                404 => [
                    'We could not find that page',
                    'The page may have moved, or the link may be incorrect. Check the address and try again.',
                ],
                419 => [
                    'Your session has expired',
                    'Refresh the page and try again. If you were submitting a form, please check whether it was saved.',
                ],
                429 => [
                    'Please wait before trying again',
                    'There have been too many requests in a short time. Wait a moment, then try again.',
                ],
                503 => [
                    'The system is temporarily unavailable',
                    'We are unable to complete your request right now. Please try again in a few minutes.',
                ],
                default => $status >= 500
                    ? [
                        'Something went wrong',
                        'An unexpected issue occurred. Please try again later. Contact your administrator if the problem continues.',
                    ]
                    : [
                        'We could not complete that request',
                        'Please check the link or your information and try again. Contact your administrator if you need help.',
                    ],
            };

            return response()->view('errors.friendly', compact('title', 'message'), $status);
        });
    })->create();
