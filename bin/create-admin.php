<?php

declare(strict_types=1);

// Create an additional administrator: php bin/create-admin.php --email=... --name="..."
require __DIR__ . '/_cli.php';
cli_require_installed();

use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;

$a = cli_args($_SERVER['argv'] ?? []);
$email = strtolower((string) ($a['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/create-admin.php --email=admin@example.com --name=\"Jane Admin\"\n");
    exit(1);
}
if (Database::value('SELECT id FROM users WHERE email = ?', [$email])) {
    fwrite(STDERR, "A user with that email already exists. Use bin/reset-password.php instead.\n");
    exit(1);
}
$pw = (string) (getenv('INFRAPILOT_ADMIN_PASSWORD') ?: cli_prompt_hidden('Password: '));
if ($p = Auth::passwordProblem($pw)) {
    fwrite(STDERR, "$p\n");
    exit(1);
}
$id = Auth::createUser((string) ($a['name'] ?? 'Administrator'), $email, $pw, 'admin');
InfraPilot\Core\Audit::log('user.create', 'user', $id, ['email' => $email, 'role' => 'admin', 'via' => 'cli']);
echo "Administrator $email created.\n";
