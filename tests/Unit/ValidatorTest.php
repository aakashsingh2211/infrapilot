<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Unit;

use InfraPilot\Core\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public static function hosts(): array
    {
        return [
            ['server01', true], ['fs01.corp.example.com', true], ['192.0.2.10', true], ['2001:db8::1', true],
            ['-oProxyCommand=x', false], ['host name', false], ['a;rm -rf /', false], ['$(id)', false], ['', false],
            [str_repeat('a', 64) . '.com', false],
        ];
    }

    #[DataProvider('hosts')]
    public function testHostValidation(string $host, bool $ok): void
    {
        $this->assertSame($ok, Validator::isHost($host));
    }

    public function testCollectsErrors(): void
    {
        $v = new Validator(['name' => '', 'email' => 'nope', 'ip' => '300.1.1.1', 'n' => '99', 'type' => 'x']);
        $v->required('name', 'Name')->email('email', 'Email')->ip('ip', 'IP')->intRange('n', 1, 10, 'N')->in('type', ['a'], 'Type');
        $this->assertFalse($v->ok());
        $this->assertSame(['name', 'email', 'ip', 'n', 'type'], array_keys($v->errors));
    }
}
