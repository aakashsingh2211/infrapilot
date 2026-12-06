<?php

declare(strict_types=1);

/**
 * Headless installation (CI, Docker, automation).
 *   php bin/install.php --admin-email=admin@example.com --admin-name="Admin" [--admin-password=...]
 *        [--org="Example Corp"] [--timezone=UTC] [--app-url=http://localhost:8080]
 *        [--db-host=127.0.0.1 --db-port=3306 --db-name=infrapilot --db-user=infrapilot --db-pass=...]
 * If --admin-password is omitted you are prompted (or INFRAPILOT_ADMIN_PASSWORD is used).
 */
require __DIR__ . '/_cli.php';

use InfraPilot\Core\Auth;
use InfraPilot\Core\Config;
use InfraPilot\Services\Installer;

$a = cli_args($_SERVER['argv'] ?? []);
if (Config::isInstalled()) {
    echo "Already installed (storage/installed.lock exists). Use bin/migrate.php to apply upgrades.\n";
    exit(0);
}
foreach (Installer::requirements() as $r) {
    printf("  [%s] %s — %s\n", $r['ok'] ? 'ok' : ($r['required'] ? 'FAIL' : 'warn'), $r['label'], $r['detail']);
}
if (!Installer::requirementsMet()) {
    fwrite(STDERR, "Requirements not met.\n");
    exit(1);
}
$email = (string) ($a['admin-email'] ?? getenv('INFRAPILOT_ADMIN_EMAIL') ?: '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "--admin-email is required.\n");
    exit(1);
}
$pw = (string) ($a['admin-password'] ?? getenv('INFRAPILOT_ADMIN_PASSWORD') ?: '');
if ($pw === '') {
    $pw = cli_prompt_hidden('Administrator password: ');
}
if ($p = Auth::passwordProblem($pw)) {
    fwrite(STDERR, "$p\n");
    exit(1);
}
$db = [
    'host' => (string) ($a['db-host'] ?? Config::get('DB_HOST', '127.0.0.1')),
    'port' => (string) ($a['db-port'] ?? Config::get('DB_PORT', '3306')),
    'name' => (string) ($a['db-name'] ?? Config::get('DB_NAME', 'infrapilot')),
    'user' => (string) ($a['db-user'] ?? Config::get('DB_USER', 'infrapilot')),
    'pass' => (string) ($a['db-pass'] ?? Config::get('DB_PASS', '')),
];
if ($err = Installer::testDatabase($db)) {
    fwrite(STDERR, "$err\n");
    exit(1);
}
Installer::install($db, (string) ($a['app-url'] ?? Config::get('APP_URL', 'http://localhost:8080')), (string) ($a['org'] ?? 'My Organisation'),
    (string) ($a['timezone'] ?? 'UTC'), (string) ($a['admin-name'] ?? 'Administrator'), $email, $pw);
echo "InfraPilot installed. Sign in as $email.\n";
