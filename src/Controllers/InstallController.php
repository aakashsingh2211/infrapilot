<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Core\Auth;
use InfraPilot\Core\Config;
use InfraPilot\Core\HttpException;
use InfraPilot\Core\RateLimiter;
use InfraPilot\Core\Response;
use InfraPilot\Core\Session;
use InfraPilot\Core\Validator;
use InfraPilot\Core\View;
use InfraPilot\Services\Installer;

/** Web setup wizard. Permanently disabled once storage/installed.lock exists. */
final class InstallController extends Controller
{
    public function form(): Response
    {
        $this->guard();
        $scheme = $this->req->isHttps() ? 'https' : 'http';
        $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string) ($this->req->server['HTTP_HOST'] ?? 'localhost'));
        return Response::html(View::render('install/index', [
            'title' => 'Install InfraPilot',
            'requirements' => Installer::requirements(),
            'met' => Installer::requirementsMet(),
            'envConfigured' => Config::isConfigured(),
            'defaults' => [
                'app_url' => "$scheme://$host" . rtrim((string) Config::get('APP_BASE_PATH', ''), '/'),
                'db_host' => Config::get('DB_HOST', '127.0.0.1'),
                'db_port' => Config::get('DB_PORT', '3306'),
                'db_name' => Config::get('DB_NAME', 'infrapilot'),
                'db_user' => Config::get('DB_USER', 'infrapilot'),
            ],
            'old' => Session::takeOld(),
            'errors' => (function () {
                $e = Session::get('_errors', []);
                Session::forget('_errors');
                return $e;
            })(),
            'flash' => Session::takeFlash(),
        ], 'layout-plain'));
    }

    public function install(): Response
    {
        $this->guard();
        if (!RateLimiter::hitSafe('install:' . $this->req->ip(), 10, 600)) {
            return $this->redirect('/install', 'error', 'Too many attempts. Wait 10 minutes.');
        }
        $p = $this->req->post;
        $v = new Validator($p);
        $v->required('org_name', 'Organisation name')->max('org_name', 120, 'Organisation name')
          ->required('admin_name', 'Administrator name')->required('admin_email', 'Administrator email')
          ->email('admin_email', 'Administrator email')->required('app_url', 'Application URL');
        $errors = $v->errors;
        if (!filter_var($p['app_url'] ?? '', FILTER_VALIDATE_URL) || !preg_match('#^https?://#', (string) ($p['app_url'] ?? ''))) {
            $errors['app_url'] = 'Enter the full URL users will open, e.g. https://monitor.example.com';
        }
        if (!in_array($p['timezone'] ?? '', \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'Choose a timezone.';
        }
        $pw = (string) ($p['admin_password'] ?? '');
        if ($problem = Auth::passwordProblem($pw)) {
            $errors['admin_password'] = $problem;
        } elseif ($pw !== ($p['admin_password_confirm'] ?? '')) {
            $errors['admin_password'] = 'Passwords do not match.';
        }
        $db = [
            'host' => trim((string) ($p['db_host'] ?? '')) ?: (string) Config::get('DB_HOST', '127.0.0.1'),
            'port' => trim((string) ($p['db_port'] ?? '')) ?: (string) Config::get('DB_PORT', '3306'),
            'name' => trim((string) ($p['db_name'] ?? '')) ?: (string) Config::get('DB_NAME', 'infrapilot'),
            'user' => trim((string) ($p['db_user'] ?? '')) ?: (string) Config::get('DB_USER', 'infrapilot'),
            'pass' => Config::isConfigured() ? (string) Config::get('DB_PASS', '') : (string) ($p['db_pass'] ?? ''),
        ];
        if (!Validator::isHost($db['host']) || !ctype_digit($db['port']) || !preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $db['name'])) {
            $errors['db_host'] = 'Check the database host, port and name.';
        } elseif (!Installer::requirementsMet()) {
            $errors['requirements'] = 'Fix the failed requirement checks first.';
        } elseif ($dbErr = Installer::testDatabase($db)) {
            $errors['db_host'] = $dbErr;
        }
        if ($errors) {
            return $this->back('/install', $errors);
        }
        try {
            Installer::install($db, (string) $p['app_url'], trim((string) $p['org_name']), (string) $p['timezone'], trim((string) $p['admin_name']), trim((string) $p['admin_email']), $pw);
        } catch (\Throwable $e) {
            error_log('Install failed: ' . $e->getMessage());
            return $this->back('/install', ['install' => 'Installation failed: ' . $e->getMessage()]);
        }
        return $this->redirect('/login', 'success', 'InfraPilot is installed. Sign in with your administrator account. The installer is now locked.');
    }

    private function guard(): void
    {
        if (Config::isInstalled()) {
            throw new HttpException(404, 'Not found');
        }
    }
}
