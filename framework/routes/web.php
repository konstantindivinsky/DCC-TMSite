<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// The only initial route deliberately exposes no environment/version data.
Route::get('/health', static fn () => response('Framework preview', 200)
    ->header('Content-Type', 'text/plain; charset=UTF-8')
    ->header('Cache-Control', 'no-store'));
