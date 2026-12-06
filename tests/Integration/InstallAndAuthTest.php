<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Integration;

use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;
use InfraPilot\Core\RateLimiter;
use InfraPilot\Core\Settings;
use InfraPilot\Services\Installer;

final class InstallAndAuthTest extends DatabaseTestCase
{
    public function testMigrationsCreateAllTablesAndAreIdempotent(): void
    {
        $tables = Database::pdo()->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['users', 'devices', 'checks', 'check_results', 'alerts', 'agents', 'metrics', 'audit_logs', 'notification_rules', 'api_tokens'] as $t) {
            $this->assertContains($t, $tables);
        }
        $this->assertSame([], Database::migrate(), 'second run applies nothing');
    }

    public function testDatabaseConnectionCheck(): void
    {
        $this->assertNull(Installer::testDatabase(self::cfg()));
        $bad = self::cfg();
        $bad['pass'] = 'definitely-wrong';
        $this->assertStringContainsString('Database connection failed', (string) Installer::testDatabase($bad));
    }

    public function testLoginSuccessFailureAndLockout(): void
    {
        $id = Auth::createUser('Ann Admin', 'Ann@Example.com', 'Secure-Pass-1', 'admin');
        $this->assertStringStartsWith('$2y$', (string) Database::value('SELECT password_hash FROM users WHERE id = ?', [$id]));

        [$u, $why] = Auth::attempt('ann@example.com', 'Secure-Pass-1');
        $this->assertSame('ok', $why);
        $this->assertSame($id, (int) $u['id']);

        [$u, $why] = Auth::attempt('nobody@example.com', 'x');
        $this->assertNull($u);
        $this->assertSame('invalid', $why);

        for ($i = 0; $i < Auth::MAX_FAILED - 1; $i++) {
            $this->assertSame('invalid', Auth::attempt('ann@example.com', 'wrong')[1]);
        }
        $this->assertSame('locked', Auth::attempt('ann@example.com', 'wrong')[1]);
        $this->assertSame('locked', Auth::attempt('ann@example.com', 'Secure-Pass-1')[1], 'correct password still blocked while locked');
    }

    public function testDisabledUserCannotLogIn(): void
    {
        $id = Auth::createUser('Off', 'off@example.com', 'Secure-Pass-1', 'viewer');
        Database::update('users', ['active' => 0], 'id = ?', [$id]);
        $this->assertSame('disabled', Auth::attempt('off@example.com', 'Secure-Pass-1')[1]);
    }

    public function testRoleHierarchy(): void
    {
        Auth::setUser(['id' => 1, 'role' => 'operator', 'name' => 'Op']);
        $this->assertTrue(Auth::can('viewer'));
        $this->assertTrue(Auth::can('operator'));
        $this->assertFalse(Auth::can('admin'));
        Auth::setUser(['id' => 2, 'role' => 'viewer', 'name' => 'V']);
        $this->assertFalse(Auth::can('operator'));
    }

    public function testRateLimiterWindow(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->assertTrue(RateLimiter::hit('t', 3, 60));
        }
        $this->assertFalse(RateLimiter::hit('t', 3, 60));
        $this->assertTrue(RateLimiter::tooMany('t', 3, 60));
        RateLimiter::clear('t');
        $this->assertTrue(RateLimiter::hit('t', 3, 60));
    }

    public function testSecretSettingsAreEncryptedAtRest(): void
    {
        Settings::set('smtp_password', 'hunter2-secret');
        $raw = (string) Database::value("SELECT value FROM settings WHERE name = 'smtp_password'");
        $this->assertStringNotContainsString('hunter2', $raw);
        $this->assertSame('hunter2-secret', Settings::get('smtp_password'));
    }
}
