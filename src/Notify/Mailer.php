<?php

declare(strict_types=1);

namespace InfraPilot\Notify;

use InfraPilot\Core\Settings;

/**
 * Dependency-free SMTP client supporting STARTTLS (587), implicit TLS (465)
 * and plain (25, internal relays) with AUTH LOGIN.
 */
class Mailer
{
    /** @var resource|null */
    private $sock = null;
    public array $transcript = [];

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption,
        private string $username,
        private string $password,
        private string $fromEmail,
        private string $fromName,
        private int $timeout = 15,
    ) {
    }

    public static function fromSettings(): self
    {
        return new self(
            (string) Settings::get('smtp_host'),
            (int) Settings::get('smtp_port', '587'),
            (string) Settings::get('smtp_encryption', 'tls'),
            (string) Settings::get('smtp_username'),
            (string) Settings::get('smtp_password'),
            (string) Settings::get('smtp_from_email'),
            (string) Settings::get('smtp_from_name', 'InfraPilot'),
        );
    }

    public function send(string $to, string $subject, string $body): void
    {
        if ($this->host === '' || $this->fromEmail === '') {
            throw new \RuntimeException('SMTP is not configured (Settings → Email).');
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Invalid recipient address');
        }
        $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]]);
        $sock = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if ($sock === false) {
            throw new \RuntimeException("Cannot connect to SMTP server: $errstr");
        }
        $this->sock = $sock;
        stream_set_timeout($sock, $this->timeout);
        try {
            $this->expect(220);
            $ehloHost = gethostname() ?: 'infrapilot.local';
            $this->cmd("EHLO $ehloHost", 250);
            if ($this->encryption === 'tls') {
                $this->cmd('STARTTLS', 220);
                if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('STARTTLS negotiation failed');
                }
                $this->cmd("EHLO $ehloHost", 250);
            }
            if ($this->username !== '') {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($this->username), 334, true);
                $this->cmd(base64_encode($this->password), 235, true);
            }
            $this->cmd('MAIL FROM:<' . $this->fromEmail . '>', 250);
            $this->cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $this->cmd('DATA', 354);
            $this->write(self::buildMessage($this->fromEmail, $this->fromName, $to, $subject, $body) . "\r\n.");
            $this->expect(250);
            $this->cmd('QUIT', 221);
        } finally {
            fclose($sock);
            $this->sock = null;
        }
    }

    public static function buildMessage(string $from, string $fromName, string $to, string $subject, string $body): string
    {
        $clean = static fn (string $s) => str_replace(["\r", "\n"], '', $s);
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . mb_encode_mimeheader($clean($fromName), 'UTF-8') . ' <' . $clean($from) . '>',
            'To: <' . $clean($to) . '>',
            'Subject: ' . mb_encode_mimeheader($clean($subject), 'UTF-8'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@infrapilot>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: InfraPilot/' . IP_VERSION,
        ];
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $lines = array_map(static fn ($l) => str_starts_with($l, '.') ? '.' . $l : $l, explode("\n", $body));
        return implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $lines);
    }

    private function write(string $line): void
    {
        fwrite($this->sock, $line . "\r\n");
    }

    private function cmd(string $line, int|array $expect, bool $secret = false): string
    {
        $this->transcript[] = 'C: ' . ($secret ? '********' : $line);
        $this->write($line);
        return $this->expect($expect);
    }

    private function expect(int|array $codes): string
    {
        $codes = (array) $codes;
        $resp = '';
        while (($line = fgets($this->sock, 515)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $this->transcript[] = 'S: ' . trim($resp);
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException('SMTP error: ' . trim(substr($resp, 0, 200)));
        }
        return $resp;
    }
}
