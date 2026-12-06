<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring;

final class CheckResult
{
    /** @param array<string,mixed> $extra data for side effects (e.g. SNMP storage rows) */
    public function __construct(
        public readonly string $status,
        public readonly string $message,
        public readonly ?float $responseMs = null,
        public readonly ?float $packetLoss = null,
        public readonly array $extra = [],
    ) {
    }

    public static function up(string $msg, ?float $ms = null, ?float $loss = null, array $extra = []): self
    {
        return new self('up', $msg, $ms, $loss, $extra);
    }

    public static function down(string $msg, ?float $ms = null, ?float $loss = null): self
    {
        return new self('down', $msg, $ms, $loss);
    }

    public static function warning(string $msg, ?float $ms = null, ?float $loss = null, array $extra = []): self
    {
        return new self('warning', $msg, $ms, $loss, $extra);
    }

    public static function unknown(string $msg): self
    {
        return new self('unknown', $msg);
    }
}
