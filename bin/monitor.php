<?php

declare(strict_types=1);

/**
 * InfraPilot scheduler — run every minute:
 *   * * * * * www-data php /var/www/infrapilot/bin/monitor.php >> /var/www/infrapilot/storage/logs/monitor.log 2>&1
 * Options: --loop (run continuously, for Docker/systemd), --once (default)
 */
require __DIR__ . '/_cli.php';

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Monitoring\CheckRunner;
use InfraPilot\Services\Maintenance;

$args = cli_args($_SERVER['argv'] ?? []);

$lockFile = IP_ROOT . '/storage/monitor.lock';
$lock = fopen($lockFile, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo '[' . gmdate('c') . "] another monitor run is in progress — skipping\n";
    exit(0);
}

$cycle = static function (): void {
    if (!InfraPilot\Core\Config::isInstalled()) {
        echo '[' . gmdate('c') . "] not installed yet — waiting\n";
        return;
    }
    $start = microtime(true);
    InfraPilot\Core\Settings::flush();
    $alerts = new AlertEngine();
    $ran = (new CheckRunner($alerts))->runDue();
    $m = new Maintenance($alerts);
    $stale = $m->staleAgents();
    $overdue = $m->overdueBackups();
    $escalated = $alerts->escalate();
    $purged = $m->purge();
    printf("[%s] checks=%d stale_agents=%d overdue_backups=%d escalated=%d purged=%d (%.2fs)\n",
        gmdate('c'), $ran, $stale, $overdue, $escalated, array_sum($purged), microtime(true) - $start);
};

if (isset($args['loop'])) {
    $interval = max(10, (int) ($args['interval'] ?? 30));
    while (true) { // @phpstan-ignore while.alwaysTrue
        try {
            InfraPilot\Core\Database::setPdo(null); // fresh connection each cycle
            $cycle();
        } catch (Throwable $e) {
            fwrite(STDERR, '[' . gmdate('c') . '] monitor error: ' . $e->getMessage() . "\n");
        }
        sleep($interval);
    }
}
try {
    $cycle();
} catch (Throwable $e) {
    fwrite(STDERR, '[' . gmdate('c') . '] monitor error: ' . $e->getMessage() . "\n");
    exit(1);
}
