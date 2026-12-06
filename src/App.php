<?php

declare(strict_types=1);

namespace InfraPilot;

use InfraPilot\Controllers as C;
use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Config;
use InfraPilot\Core\Csrf;
use InfraPilot\Core\HttpException;
use InfraPilot\Core\Request;
use InfraPilot\Core\Response;
use InfraPilot\Core\Router;
use InfraPilot\Core\Session;
use InfraPilot\Core\View;

final class App
{
    public static function routes(): Router
    {
        $r = new Router();
        // Public
        $r->get('/login', [C\AuthController::class, 'loginForm'], null);
        $r->post('/login', [C\AuthController::class, 'login'], null);
        $r->post('/logout', [C\AuthController::class, 'logout'], 'viewer');
        $r->get('/forgot-password', [C\AuthController::class, 'forgotForm'], null);
        $r->post('/forgot-password', [C\AuthController::class, 'forgot'], null);
        $r->get('/reset-password', [C\AuthController::class, 'resetForm'], null);
        $r->post('/reset-password', [C\AuthController::class, 'reset'], null);
        $r->get('/health', [C\ApiController::class, 'health'], null);

        // Dashboard
        $r->get('/', [C\DashboardController::class, 'index']);
        $r->get('/dashboard/data', [C\DashboardController::class, 'data']);

        // Devices & checks
        $r->get('/devices', [C\DeviceController::class, 'index']);
        $r->get('/devices/create', [C\DeviceController::class, 'create'], 'operator');
        $r->post('/devices', [C\DeviceController::class, 'store']);
        $r->get('/devices/export', [C\DeviceController::class, 'export']);
        $r->post('/devices/import', [C\DeviceController::class, 'import']);
        $r->get('/devices/{id}', [C\DeviceController::class, 'show']);
        $r->get('/devices/{id}/edit', [C\DeviceController::class, 'edit'], 'operator');
        $r->post('/devices/{id}', [C\DeviceController::class, 'update']);
        $r->post('/devices/{id}/delete', [C\DeviceController::class, 'destroy']);
        $r->post('/devices/{id}/agent', [C\DeviceController::class, 'issueAgent']);
        $r->post('/devices/{id}/agent/revoke', [C\DeviceController::class, 'revokeAgent']);
        $r->post('/devices/{id}/run-checks', [C\DeviceController::class, 'runChecks']);
        $r->post('/devices/{id}/checks', [C\DeviceController::class, 'addCheck']);
        $r->post('/checks/{id}/delete', [C\DeviceController::class, 'deleteCheck']);
        $r->post('/checks/{id}/toggle', [C\DeviceController::class, 'toggleCheck']);

        // Alerts
        $r->get('/alerts', [C\AlertController::class, 'index']);
        $r->post('/alerts/{id}/ack', [C\AlertController::class, 'ack']);
        $r->post('/alerts/{id}/resolve', [C\AlertController::class, 'resolve']);

        // Reports
        $r->get('/reports', [C\ReportController::class, 'index']);
        $r->get('/reports/view', [C\ReportController::class, 'show']);

        // Users (admin)
        $r->get('/users', [C\UserController::class, 'index'], 'admin');
        $r->get('/users/create', [C\UserController::class, 'create'], 'admin');
        $r->post('/users', [C\UserController::class, 'store'], 'admin');
        $r->get('/users/{id}/edit', [C\UserController::class, 'edit'], 'admin');
        $r->post('/users/{id}', [C\UserController::class, 'update'], 'admin');
        $r->post('/users/{id}/delete', [C\UserController::class, 'destroy'], 'admin');
        $r->get('/audit', [C\UserController::class, 'audit'], 'admin');
        $r->get('/logins', [C\UserController::class, 'logins'], 'admin');

        // Settings (admin)
        $r->get('/settings', [C\SettingsController::class, 'index'], 'admin');
        $r->post('/settings', [C\SettingsController::class, 'save'], 'admin');
        $r->post('/settings/test-email', [C\SettingsController::class, 'testEmail'], 'admin');
        $r->post('/settings/rules', [C\SettingsController::class, 'storeRule'], 'admin');
        $r->post('/settings/rules/{id}/delete', [C\SettingsController::class, 'deleteRule'], 'admin');
        $r->post('/settings/purge', [C\SettingsController::class, 'purge'], 'admin');

        // Account
        $r->get('/account', [C\AccountController::class, 'index']);
        $r->post('/account/password', [C\AccountController::class, 'password'], 'viewer');
        $r->post('/account/tokens', [C\AccountController::class, 'createToken'], 'viewer');
        $r->post('/account/tokens/{id}/revoke', [C\AccountController::class, 'revokeToken'], 'viewer');

        // Agent downloads (signed-in users)
        $r->get('/agents/linux', [C\ApiController::class, 'downloadLinuxAgent']);
        $r->get('/agents/windows', [C\ApiController::class, 'downloadWindowsAgent']);

        // REST API (token auth inside the controller)
        $r->get('/api/v1/status', [C\ApiController::class, 'status'], 'api');
        $r->get('/api/v1/devices', [C\ApiController::class, 'devices'], 'api');
        $r->post('/api/v1/devices', [C\ApiController::class, 'createDevice'], 'api');
        $r->get('/api/v1/devices/{id}', [C\ApiController::class, 'device'], 'api');
        $r->get('/api/v1/alerts', [C\ApiController::class, 'alerts'], 'api');
        $r->post('/api/v1/alerts/{id}/ack', [C\ApiController::class, 'ackAlert'], 'api');
        $r->post('/api/v1/agent/report', [C\ApiController::class, 'agentReport'], 'api');
        $r->post('/api/v1/agent/backup', [C\ApiController::class, 'backupReport'], 'api');

        // Installer (only reachable before installation)
        $r->get('/install', [C\InstallController::class, 'form'], null);
        $r->post('/install', [C\InstallController::class, 'install'], null);
        return $r;
    }

    public static function handle(Request $req): Response
    {
        Audit::$ip = $req->ip();
        $isApi = str_starts_with($req->path, '/api/');
        $installed = Config::isInstalled();

        if (!$installed && !$isApi && $req->path !== '/install' && !str_starts_with($req->path, '/assets')) {
            return Response::redirect(url('/install'));
        }
        if ($installed && $req->path === '/install') {
            return self::error(404, 'Not found');
        }

        if (!$isApi) {
            Session::start($req->isHttps());
        }

        try {
            $match = self::routes()->match($req->method, $req->path);
            if ($match === null) {
                throw new HttpException(404, 'Page not found');
            }
            $role = $match['role'];
            if ($role !== null && $role !== 'api') {
                if (!Auth::check()) {
                    if ($req->method === 'GET') {
                        Session::set('intended', $req->path);
                    }
                    return Response::redirect(url('/login'));
                }
                if (!Auth::can($role)) {
                    throw new HttpException(403, 'You do not have permission to do that.');
                }
            }
            if (!$isApi && $req->method === 'POST' && !Csrf::validate($req->post['_token'] ?? null)) {
                throw new HttpException(419, 'Your form expired. Please go back, refresh the page and try again.');
            }
            [$class, $method] = $match['handler'];
            $controller = new $class($req);
            $result = $controller->$method(...array_values($match['params']));
            return $result instanceof Response ? $result : Response::html((string) $result);
        } catch (HttpException $e) {
            return $isApi ? Response::json(['error' => $e->getMessage() ?: 'Error'], $e->status) : self::error($e->status, $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[InfraPilot] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $msg = Config::bool('APP_DEBUG') ? $e->getMessage() : 'An unexpected error occurred. Details were written to the server log.';
            return $isApi ? Response::json(['error' => 'Internal server error'], 500) : self::error(500, $msg);
        }
    }

    public static function error(int $status, string $message): Response
    {
        $titles = [403 => 'Access denied', 404 => 'Not found', 405 => 'Method not allowed', 419 => 'Session expired', 500 => 'Something went wrong'];
        try {
            $html = View::render('errors/error', ['status' => $status, 'title' => $titles[$status] ?? 'Error', 'message' => $message], 'layout-plain');
        } catch (\Throwable) {
            $html = '<h1>' . $status . '</h1><p>' . e($message) . '</p>';
        }
        return Response::html($html, $status);
    }

    public static function securityHeaders(bool $https): void
    {
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
