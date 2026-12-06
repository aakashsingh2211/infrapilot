<?php

declare(strict_types=1);

use InfraPilot\Core\Csrf;
use InfraPilot\Core\Settings;

/** Escape a value for safe HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Current UTC time formatted for the database. */
function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Convert a UTC database timestamp to the organisation timezone for display. */
function fmt_time(?string $utc, string $format = 'Y-m-d H:i'): string
{
    if ($utc === null || $utc === '') {
        return '—';
    }
    try {
        $tz = new DateTimeZone(Settings::get('timezone', 'UTC') ?: 'UTC');
    } catch (Throwable) {
        $tz = new DateTimeZone('UTC');
    }
    $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $dt->setTimezone($tz)->format($format);
}

/** Human friendly "x ago" string for a UTC timestamp. */
function time_ago(?string $utc): string
{
    if ($utc === null || $utc === '') {
        return 'never';
    }
    $diff = time() - strtotime($utc . ' UTC');
    if ($diff < 0) {
        return 'just now';
    }
    return match (true) {
        $diff < 60 => $diff . 's ago',
        $diff < 3600 => intdiv($diff, 60) . 'm ago',
        $diff < 86400 => intdiv($diff, 3600) . 'h ago',
        default => intdiv($diff, 86400) . 'd ago',
    };
}

function format_duration(?int $seconds): string
{
    if ($seconds === null) {
        return '—';
    }
    $d = intdiv($seconds, 86400);
    $h = intdiv($seconds % 86400, 3600);
    $m = intdiv($seconds % 3600, 60);
    if ($d > 0) {
        return "{$d}d {$h}h";
    }
    if ($h > 0) {
        return "{$h}h {$m}m";
    }
    return "{$m}m";
}

/** Hidden CSRF input for forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

/** Build an application URL relative to the configured base path. */
function url(string $path = '/'): string
{
    $base = rtrim((string) InfraPilot\Core\Config::get('APP_BASE_PATH', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = IP_ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? substr(md5((string) filemtime($file)), 0, 8) : IP_VERSION;
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

/** Generate a URL-safe random token. */
function random_token(int $bytes = 32): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function status_label(string $status): string
{
    return match ($status) {
        'up' => 'Online',
        'down' => 'Offline',
        'warning' => 'Warning',
        'paused' => 'Paused',
        default => 'Unknown',
    };
}

/** Inline SVG icon from the sprite in views/partials/icons.php. */
function icon(string $name, string $class = 'ic'): string
{
    return '<svg class="' . e($class) . '" aria-hidden="true"><use href="#i-' . e($name) . '"></use></svg>';
}

function status_badge(string $status): string
{
    return '<span class="badge st-' . e($status) . '"><i class="dot"></i>' . e(status_label($status)) . '</span>';
}

function severity_badge(string $sev): string
{
    return '<span class="sev sev-' . e($sev) . '">' . e(ucfirst($sev)) . '</span>';
}

/** Percentage bar; width is applied by app.js (CSP forbids inline styles). */
function pct_bar(?float $pct, ?string $metric = null): string
{
    if ($pct === null) {
        return '<span class="muted">—</span>';
    }
    $level = 'ok';
    if ($metric !== null) {
        $warn = (float) InfraPilot\Core\Settings::get($metric . '_warning', '80');
        $crit = (float) InfraPilot\Core\Settings::get($metric . '_critical', '90');
        $level = $pct >= $crit ? 'crit' : ($pct >= $warn ? 'warn' : 'ok');
    }
    return '<span class="pbar pbar-' . $level . '"><span data-pct="' . e(round($pct, 1)) . '"></span></span><span class="pval">' . e(number_format($pct, 1)) . '%</span>';
}

function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<p class="field-err">' . e($errors[$field]) . '</p>' : '';
}

function old(array $old, string $key, mixed $fallback = ''): string
{
    return (string) ($old[$key] ?? $fallback ?? '');
}

function type_label(string $type): string
{
    return InfraPilot\Controllers\DeviceController::TYPES[$type] ?? ucfirst($type);
}

function fmt_pct(?float $v, int $dec = 2): string
{
    return $v === null ? '—' : number_format($v, $dec) . '%';
}
