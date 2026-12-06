<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Integration;

use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that need a real MySQL/MariaDB database.
 * The schema is rebuilt from the migrations once per test run and all
 * tables are truncated before every test.
 */
abstract class DatabaseTestCase extends TestCase
{
    private static bool $migrated = false;
    private static ?string $skip = null;

    public static function cfg(): array
    {
        return [
            'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('TEST_DB_PORT') ?: '3306',
            'name' => getenv('TEST_DB_NAME') ?: 'infrapilot_test',
            'user' => getenv('TEST_DB_USER') ?: 'infrapilot',
            'pass' => getenv('TEST_DB_PASS') ?: '',
        ];
    }

    protected function setUp(): void
    {
        if (self::$skip !== null) {
            $this->markTestSkipped(self::$skip);
        }
        try {
            $pdo = Database::connect(self::cfg());
        } catch (\PDOException $e) {
            self::$skip = 'Test database unavailable: ' . $e->getMessage();
            $this->markTestSkipped(self::$skip);
        }
        Database::setPdo($pdo);
        if (!self::$migrated) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
                $pdo->exec("DROP TABLE `$t`");
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            Database::migrate($pdo);
            self::$migrated = true;
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            if ($t !== 'schema_migrations') {
                $pdo->exec("TRUNCATE TABLE `$t`");
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        Settings::flush();
        Auth::setUser(null);
    }

    protected function device(array $over = []): int
    {
        return Database::insert('devices', $over + [
            'name' => 'Test device ' . bin2hex(random_bytes(3)),
            'ip_address' => '192.0.2.1',
            'device_type' => 'server',
            'created_at' => now_utc(),
            'updated_at' => now_utc(),
        ]);
    }
}
