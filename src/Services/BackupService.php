<?php

declare(strict_types=1);

namespace InfraPilot\Services;

use InfraPilot\Core\Config;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;

/**
 * Logical database backup to gzip'd SQL (no mysqldump binary required) and
 * restore. Backups are written to storage/backups (outside the web root).
 */
final class BackupService
{
    public static function dir(): string
    {
        $d = Config::get('BACKUP_DIR') ?: (Config::root() . '/storage/backups');
        return rtrim($d, '/');
    }

    public static function create(): string
    {
        $dir = self::dir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new \RuntimeException("Cannot create backup directory $dir");
        }
        $file = $dir . '/infrapilot-' . gmdate('Ymd-His') . '.sql.gz';
        $gz = gzopen($file, 'wb6');
        if ($gz === false) {
            throw new \RuntimeException("Cannot write $file");
        }
        $pdo = Database::pdo();
        gzwrite($gz, "-- InfraPilot backup " . gmdate('c') . " (version " . IP_VERSION . ")\nSET FOREIGN_KEY_CHECKS=0;\n");
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            if (!preg_match('/^[a-z_]+$/', $table)) {
                continue;
            }
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(\PDO::FETCH_NUM)[1];
            gzwrite($gz, "\nDROP TABLE IF EXISTS `$table`;\n$create;\n");
            $stmt = $pdo->query("SELECT * FROM `$table`");
            $batch = [];
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $batch[] = '(' . implode(',', array_map(static fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
                if (count($batch) >= 200) {
                    gzwrite($gz, "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
            }
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        @chmod($file, 0600);
        self::rotate();
        return $file;
    }

    public static function rotate(): void
    {
        $keep = max(1, (int) Settings::get('backup_keep', '7'));
        $files = glob(self::dir() . '/infrapilot-*.sql.gz') ?: [];
        rsort($files);
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }

    public static function restore(string $file): int
    {
        $sql = (string) gzdecode((string) file_get_contents($file));
        if (!str_starts_with($sql, '-- InfraPilot backup')) {
            throw new \RuntimeException('Not an InfraPilot backup file');
        }
        $pdo = Database::pdo();
        $n = 0;
        // Statements end with ";\n" at line end; values never contain a raw newline-terminated ";\n" because PDO::quote escapes newlines.
        foreach (preg_split('/;\n/', $sql) ?: [] as $stmt) {
            $stmt = trim(preg_replace('/^--.*$/m', '', $stmt) ?? '');
            if ($stmt !== '') {
                $pdo->exec($stmt);
                $n++;
            }
        }
        return $n;
    }
}
