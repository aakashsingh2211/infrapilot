<?php

declare(strict_types=1);

// Apply pending database migrations (run after every upgrade).
require __DIR__ . '/_cli.php';
cli_require_installed();
$applied = InfraPilot\Core\Database::migrate();
echo $applied ? 'Applied: ' . implode(', ', $applied) . "\n" : "Database is up to date.\n";
