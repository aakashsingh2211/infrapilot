<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring\Checks;

use InfraPilot\Core\Validator;
use InfraPilot\Monitoring\CheckResult;

/**
 * ICMP ping using the operating system's ping binary (no root needed for PHP).
 * Measures packet loss and average round-trip time.
 */
final class PingCheck implements CheckInterface
{
    public function run(array $check): CheckResult
    {
        $host = $check['target'];
        if (!Validator::isHost($host) || str_starts_with($host, '-')) {
            return CheckResult::unknown('Invalid host');
        }
        $count = max(1, min(10, (int) ($check['params']['count'] ?? 3)));
        $timeout = max(1, min(30, (int) $check['timeout_seconds']));
        $cmd = self::command($host, $count, $timeout);
        if ($cmd === null) {
            return CheckResult::unknown('ping binary not found on monitoring server');
        }
        $output = [];
        $code = 0;
        exec($cmd . ' 2>&1', $output, $code);
        [$loss, $avg] = self::parse(implode("\n", $output));
        if ($loss === null) {
            return CheckResult::down('No reply (' . trim(substr(end($output) ?: 'ping failed', 0, 120)) . ')', null, 100.0);
        }
        if ($loss >= 100.0) {
            return CheckResult::down('100% packet loss', null, 100.0);
        }
        $lossWarn = (float) ($check['params']['loss_warning'] ?? 20);
        if ($loss >= $lossWarn) {
            return CheckResult::warning(sprintf('%.0f%% packet loss, avg %.1f ms', $loss, $avg ?? 0), $avg, $loss);
        }
        return CheckResult::up(sprintf('Reply in %.1f ms, %.0f%% loss', $avg ?? 0, $loss), $avg, $loss);
    }

    public static function command(string $host, int $count, int $timeout): ?string
    {
        $h = escapeshellarg($host);
        if (PHP_OS_FAMILY === 'Windows') {
            return sprintf('ping -n %d -w %d %s', $count, $timeout * 1000, $h);
        }
        $bin = is_executable('/usr/bin/ping') ? '/usr/bin/ping' : (is_executable('/bin/ping') ? '/bin/ping' : null);
        if ($bin === null) {
            return null;
        }
        $flag = str_contains($host, ':') ? ' -6' : '';
        return sprintf('%s%s -n -c %d -W %d -i 0.2 %s', $bin, $flag, $count, $timeout, $h);
    }

    /** @return array{0:?float,1:?float} [packet loss %, avg rtt ms] */
    public static function parse(string $out): array
    {
        $loss = null;
        $avg = null;
        if (preg_match('/([\d.]+)%\s*(packet\s*)?loss/i', $out, $m)) {
            $loss = (float) $m[1];
        }
        if (preg_match('#=\s*[\d.]+/([\d.]+)/[\d.]+#', $out, $m)) {         // Linux/macOS: min/avg/max
            $avg = (float) $m[1];
        } elseif (preg_match('/Average\s*=\s*(\d+)\s*ms/i', $out, $m)) {   // Windows
            $avg = (float) $m[1];
        }
        return [$loss, $avg];
    }
}
