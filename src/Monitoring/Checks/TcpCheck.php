<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring\Checks;

use InfraPilot\Core\Validator;
use InfraPilot\Monitoring\CheckResult;

/** TCP port availability (e.g. RDP 3389, SSH 22, SMB 445, MySQL 3306). */
final class TcpCheck implements CheckInterface
{
    public function run(array $check): CheckResult
    {
        $host = $check['target'];
        $port = (int) ($check['port'] ?? 0);
        if (!Validator::isHost($host) || $port < 1 || $port > 65535) {
            return CheckResult::unknown('Invalid host or port');
        }
        $timeout = max(1, min(30, (int) $check['timeout_seconds']));
        $addr = str_contains($host, ':') && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[$host]" : $host;
        $start = hrtime(true);
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client("tcp://$addr:$port", $errno, $errstr, $timeout);
        $ms = round((hrtime(true) - $start) / 1e6, 2);
        if ($sock === false) {
            return CheckResult::down("Port $port closed or unreachable" . ($errstr ? " ($errstr)" : ''), $ms);
        }
        fclose($sock);
        return CheckResult::up("Port $port open ({$ms} ms)", $ms);
    }
}
