<?php
declare(strict_types=1);

// Experimental framework entry point, never the current preview docroot.
// Explicit opt-in from trusted host configuration. Until dependencies are
// locked and verified, this remains disabled, including on localhost.
if (getenv('TM_FRAMEWORK_PREVIEW') !== '1'
    || !is_file(__DIR__.'/../../composer.lock')
    || !is_file(__DIR__.'/../../vendor/autoload.php')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('Framework preview unavailable.');
}

define('LARAVEL_START', microtime(true));
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->handleRequest(Illuminate\Http\Request::capture());
