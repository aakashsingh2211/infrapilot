<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Unit;

use InfraPilot\Core\Auth;
use InfraPilot\Core\Crypto;
use InfraPilot\Core\Response;
use InfraPilot\Notify\Mailer;
use PHPUnit\Framework\TestCase;

final class SecurityPrimitivesTest extends TestCase
{
    public function testCryptoRoundTripAndTamperDetection(): void
    {
        $enc = Crypto::encrypt('smtp-secret');
        $this->assertStringStartsWith('enc:v1:', $enc);
        $this->assertNotSame(Crypto::encrypt('smtp-secret'), $enc, 'random IV');
        $this->assertSame('smtp-secret', Crypto::decrypt($enc));
        $raw = base64_decode(substr($enc, 7));
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
        $this->assertSame('', Crypto::decrypt('enc:v1:' . base64_encode($raw)));
    }

    public function testPasswordPolicy(): void
    {
        $this->assertNotNull(Auth::passwordProblem('short1'));
        $this->assertNotNull(Auth::passwordProblem('onlyletterslong'));
        $this->assertNotNull(Auth::passwordProblem('1234567890123'));
        $this->assertNull(Auth::passwordProblem('Correct-Horse-9'));
    }

    public function testEscapingHelper(): void
    {
        $this->assertSame('&lt;script&gt;&quot;x&quot;&#039;', e('<script>"x"\''));
    }

    public function testCsvNeutralisesFormulaInjection(): void
    {
        $r = Response::csv('x.csv', ['a', 'b'], [['=HYPERLINK("http://evil")', '-5'], ['@SUM(1)', 'ok']]);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://evil\"\")\"", $r->body);
        $this->assertStringContainsString(',-5', $r->body, 'numbers untouched');
        $this->assertStringContainsString("'@SUM(1)", $r->body);
    }

    public function testMailerPreventsHeaderInjectionAndDotStuffs(): void
    {
        $msg = Mailer::buildMessage('a@example.com', "Evil\r\nBcc: x@evil.test", 'b@example.com', "Hi\r\nBcc: y@evil.test", "line\n.hidden\nend");
        [$headers, $body] = explode("\r\n\r\n", $msg, 2);
        $this->assertDoesNotMatchRegularExpression('/^Bcc:/mi', $headers);
        $this->assertStringContainsString("\r\n..hidden\r\n", "\r\n" . $body . "\r\n");
    }
}
