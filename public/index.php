<?php

declare(strict_types=1);

// Front controller. The web server document root must point at this /public directory.
require dirname(__DIR__) . '/src/bootstrap.php';

use InfraPilot\App;
use InfraPilot\Core\Request;

// Let the PHP built-in server serve static assets directly.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

$request = Request::fromGlobals();
App::securityHeaders($request->isHttps());
App::handle($request)->send();
