<?php

declare(strict_types=1);

// Restore a backup created by bin/backup.php:  php bin/restore.php storage/backups/infrapilot-YYYYmmdd-HHMMSS.sql.gz --yes
require __DIR__ . '/_cli.php';

$a = cli_args($_SERVER['argv'] ?? []);
$file = $a['_'][0] ?? '';
if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Usage: php bin/restore.php <backup.sql.gz> --yes\n");
    exit(1);
}
if (!isset($a['yes'])) {
    fwrite(STDERR, "This REPLACES all InfraPilot data with the backup contents. Re-run with --yes to continue.\n");
    exit(1);
}
$n = InfraPilot\Services\BackupService::restore($file);
echo "Restored ($n statements). Run php bin/migrate.php if the backup came from an older version.\n";
