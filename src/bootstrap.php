<?php

declare(strict_types=1);

/*
 * InfraPilot bootstrap: autoloading, configuration and error handling.
 * Shared by the web front controller, CLI scripts and tests.
 */

define('IP_ROOT', dirname(__DIR__));
define('IP_VERSION', '1.0.0');

spl_autoload_register(static function (string $class): void {
    $prefix = 'InfraPilot\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/helpers.php';
require __DIR__ . '/Core/Http.php'; // Request, Response, HttpException

InfraPilot\Core\Config::load(IP_ROOT);

date_default_timezone_set('UTC');

$debug = InfraPilot\Core\Config::bool('APP_DEBUG', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
$logDir = IP_ROOT . '/storage/logs';
if (is_dir($logDir) && is_writable($logDir)) {
    ini_set('error_log', $logDir . '/php-error.log');
}
