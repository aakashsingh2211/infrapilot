<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Unit;

use InfraPilot\Core\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testParsesQuotedAndPlainValues(): void
    {
        $v = Config::parse("# comment\nDB_HOST=db\nDB_PASS=\"p@ss \\\"word\\\"\"\nAPP_URL='http://x'\ninvalid line\nlower=ignored\n");
        $this->assertSame('db', $v['DB_HOST']);
        $this->assertSame('p@ss "word"', $v['DB_PASS']);
        $this->assertSame('http://x', $v['APP_URL']);
        $this->assertArrayNotHasKey('lower', $v);
    }

    public function testWriteEnvRoundTripsSpecialCharacters(): void
    {
        $file = sys_get_temp_dir() . '/ip-env-' . bin2hex(random_bytes(4));
        putenv('INFRAPILOT_ENV_FILE=' . $file);
        try {
            Config::writeEnv(['DB_PASS' => 'a b"c\\d#e=f', 'DB_NAME' => 'plain']);
            $parsed = Config::parse((string) file_get_contents($file));
            $this->assertSame('a b"c\\d#e=f', $parsed['DB_PASS']);
            $this->assertSame('plain', $parsed['DB_NAME']);
            $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));
        } finally {
            @unlink($file);
            putenv('INFRAPILOT_ENV_FILE=tests/.env.testing');
            Config::load(IP_ROOT);
        }
    }
}
