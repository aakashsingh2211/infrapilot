<?php

declare(strict_types=1);

namespace InfraPilot\Services;

use InfraPilot\Core\Auth;
use InfraPilot\Core\Config;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;

/** Installation logic shared by the web wizard and bin/install.php. */
final class Installer
{
    public const REQUIRED_EXTENSIONS = ['pdo_mysql', 'openssl', 'mbstring', 'curl', 'json', 'zlib'];
    public const OPTIONAL_EXTENSIONS = ['snmp' => 'SNMP checks (falls back to snmpget CLI)', 'sockets' => 'not required'];

    /** @return list<array{label:string,ok:bool,detail:string,required:bool}> */
    public static function requirements(): array
    {
        $root = Config::root();
        $out = [[
            'label' => 'PHP 8.2 or later',
            'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'detail' => 'Running ' . PHP_VERSION,
            'required' => true,
        ]];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $out[] = ['label' => "PHP extension: $ext", 'ok' => extension_loaded($ext), 'detail' => extension_loaded($ext) ? 'loaded' : 'missing', 'required' => true];
        }
        $out[] = ['label' => 'PHP extension: snmp (optional)', 'ok' => extension_loaded('snmp') || is_executable('/usr/bin/snmpget'), 'detail' => extension_loaded('snmp') ? 'loaded' : (is_executable('/usr/bin/snmpget') ? 'using snmpget CLI' : 'SNMP checks unavailable'), 'required' => false];
        $out[] = ['label' => 'ping binary (optional)', 'ok' => \InfraPilot\Monitoring\Checks\PingCheck::command('127.0.0.1', 1, 1) !== null, 'detail' => 'needed for ICMP checks', 'required' => false];
        $storage = $root . '/storage';
        $out[] = ['label' => 'storage/ is writable', 'ok' => is_writable($storage), 'detail' => $storage, 'required' => true];
        $envWritable = Config::isConfigured() || is_writable(dirname(Config::envFile()));
        $out[] = ['label' => '.env can be written', 'ok' => $envWritable, 'detail' => Config::isConfigured() ? 'configured via environment' : Config::envFile(), 'required' => true];
        return $out;
    }

    public static function requirementsMet(): bool
    {
        foreach (self::requirements() as $r) {
            if ($r['required'] && !$r['ok']) {
                return false;
            }
        }
        return true;
    }

    /** Test a database connection. Returns null on success or an error message. */
    public static function testDatabase(array $db): ?string
    {
        try {
            $pdo = Database::connect($db);
            $ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            if (stripos($ver, 'mariadb') === false && version_compare($ver, '8.0.0', '<')) {
                return "MySQL $ver is too old — MySQL 8.0+ or MariaDB 10.6+ is required.";
            }
            return null;
        } catch (\PDOException $e) {
            return 'Database connection failed: ' . preg_replace('/\(.*?password.*?\)/i', '', $e->getMessage());
        }
    }

    /**
     * Perform installation.
     * @param array{host:string,port:string,name:string,user:string,pass:string} $db
     */
    public static function install(array $db, string $appUrl, string $org, string $timezone, string $adminName, string $adminEmail, string $adminPassword): void
    {
        if (Config::isInstalled()) {
            throw new \RuntimeException('InfraPilot is already installed.');
        }
        if (!Config::isConfigured()) {
            Config::writeEnv([
                'APP_URL' => rtrim($appUrl, '/'),
                'APP_KEY' => bin2hex(random_bytes(32)),
                'APP_DEBUG' => 'false',
                'DB_HOST' => $db['host'],
                'DB_PORT' => $db['port'],
                'DB_NAME' => $db['name'],
                'DB_USER' => $db['user'],
                'DB_PASS' => $db['pass'],
            ]);
        }
        Database::setPdo(null);
        Database::migrate();
        Settings::flush();
        Settings::set('org_name', $org);
        Settings::set('timezone', $timezone);
        if (Database::value('SELECT id FROM users WHERE email = ?', [strtolower($adminEmail)]) === null) {
            Auth::createUser($adminName, $adminEmail, $adminPassword, 'admin');
        }
        file_put_contents(Config::lockFile(), 'installed ' . gmdate('c') . ' version ' . IP_VERSION . "\n");
    }
}
