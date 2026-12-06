<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring\Checks;

use InfraPilot\Core\Settings;
use InfraPilot\Monitoring\CheckResult;

/**
 * HTTP/HTTPS availability: status code, optional keyword, response time and
 * TLS certificate expiry.
 */
final class HttpCheck implements CheckInterface
{
    public function run(array $check): CheckResult
    {
        $url = $check['target'];
        if (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return CheckResult::unknown('Target must be a full http:// or https:// URL');
        }
        $p = $check['params'];
        $timeout = max(1, min(60, (int) $check['timeout_seconds']));
        $verify = ($p['verify_tls'] ?? '1') !== '0';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_CERTINFO => str_starts_with(strtolower($url), 'https'),
            CURLOPT_USERAGENT => 'InfraPilot-Monitor/' . IP_VERSION,
            CURLOPT_NOBODY => ($p['method'] ?? 'GET') === 'HEAD',
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ms = round((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000, 2);
        $certInfo = curl_getinfo($ch, CURLINFO_CERTINFO);

        if ($errno !== 0) {
            return CheckResult::down('Request failed: ' . substr($error, 0, 180), $ms);
        }

        [$min, $max] = self::expectedRange((string) ($p['expected_status'] ?? '200-399'));
        if ($code < $min || $code > $max) {
            return CheckResult::down("HTTP $code (expected {$min}-{$max})", $ms);
        }
        $keyword = (string) ($p['keyword'] ?? '');
        if ($keyword !== '' && is_string($body) && !str_contains($body, $keyword)) {
            return CheckResult::down("HTTP $code but keyword not found", $ms);
        }

        $notes = [];
        $warn = false;
        $days = self::certDaysLeft((array) $certInfo);
        if ($days !== null) {
            $notes[] = "TLS cert expires in {$days}d";
            if ($days <= (int) ($p['cert_warning_days'] ?? 14)) {
                $warn = true;
            }
        }
        $slow = (int) (Settings::get('http_slow_ms', '2000'));
        if ($ms > $slow) {
            $warn = true;
            $notes[] = 'slow response';
        }
        $msg = "HTTP $code in {$ms} ms" . ($notes ? ' · ' . implode(', ', $notes) : '');
        return $warn ? CheckResult::warning($msg, $ms) : CheckResult::up($msg, $ms);
    }

    /** @return array{0:int,1:int} */
    public static function expectedRange(string $spec): array
    {
        if (preg_match('/^(\d{3})\s*-\s*(\d{3})$/', trim($spec), $m)) {
            return [(int) $m[1], (int) $m[2]];
        }
        if (preg_match('/^\d{3}$/', trim($spec))) {
            return [(int) $spec, (int) $spec];
        }
        return [200, 399];
    }

    public static function certDaysLeft(array $certInfo): ?int
    {
        $first = $certInfo[0] ?? null;
        if (!is_array($first) || empty($first['Expire date'])) {
            return null;
        }
        $ts = strtotime((string) $first['Expire date']);
        return $ts === false ? null : (int) floor(($ts - time()) / 86400);
    }
}
