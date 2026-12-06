<?php

declare(strict_types=1);

// Create a compressed database backup in storage/backups (or BACKUP_DIR). Schedule daily.
require __DIR__ . '/_cli.php';
cli_require_installed();
$file = InfraPilot\Services\BackupService::create();
printf("Backup written: %s (%s KB)\n", $file, number_format(filesize($file) / 1024, 1));
