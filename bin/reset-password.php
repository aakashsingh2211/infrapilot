<?php

declare(strict_types=1);

// Reset a user's password and clear lockout: php bin/reset-password.php --email=user@example.com
require __DIR__ . '/_cli.php';
cli_require_installed();

use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;

$a = cli_args($_SERVER['argv'] ?? []);
$email = strtolower((string) ($a['email'] ?? ''));
$u = Database::one('SELECT id FROM users WHERE email = ?', [$email]);
if ($u === null) {
    fwrite(STDERR, "No user with that email.\n");
    exit(1);
}
$pw = (string) (getenv('INFRAPILOT_NEW_PASSWORD') ?: cli_prompt_hidden('New password: '));
if ($p = Auth::passwordProblem($pw)) {
    fwrite(STDERR, "$p\n");
    exit(1);
}
Database::update('users', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'failed_logins' => 0, 'locked_until' => null, 'active' => 1, 'updated_at' => now_utc()], 'id = ?', [$u['id']]);
InfraPilot\Core\Audit::log('auth.password_reset', 'user', (int) $u['id'], ['via' => 'cli']);
echo "Password updated for $email.\n";
