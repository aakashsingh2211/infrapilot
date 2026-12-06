<?php

declare(strict_types=1);

/**
 * Email the daily summary to Settings → Email → "Daily summary recipients".
 *   0 7 * * * www-data php /var/www/infrapilot/bin/report.php daily
 * Use --print to output the report instead of emailing it.
 */
require __DIR__ . '/_cli.php';
cli_require_installed();

use InfraPilot\Core\Settings;
use InfraPilot\Notify\Mailer;
use InfraPilot\Services\ReportService;

$a = cli_args($_SERVER['argv'] ?? []);
$text = ReportService::dailyText((string) Settings::get('org_name'));
if (isset($a['print'])) {
    echo $text;
    exit(0);
}
$recipients = array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) Settings::get('daily_report_recipients')) ?: []));
if (!$recipients) {
    fwrite(STDERR, "No daily report recipients configured (Settings → Email & Telegram).\n");
    exit(1);
}
$mailer = Mailer::fromSettings();
$fail = 0;
foreach ($recipients as $to) {
    try {
        $mailer->send($to, '[InfraPilot] Daily infrastructure summary — ' . Settings::get('org_name'), $text);
        echo "Sent to $to\n";
    } catch (Throwable $e) {
        $fail++;
        fwrite(STDERR, "Failed for $to: " . $e->getMessage() . "\n");
    }
}
exit($fail ? 1 : 0);
