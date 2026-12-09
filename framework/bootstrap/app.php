<?php
declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// Deliberately isolated from the existing public preview. No commerce,
// admin, authentication, mail, queue or payment routes are registered.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Future authenticated administration requires framework-backed
        // authorization, CSRF, MFA and explicit session configuration.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // No custom exception disclosure.
    })
    ->create();
