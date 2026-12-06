<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/** Small input validation helper. */
final class Validator
{
    /** @var array<string,string> */
    public array $errors = [];

    public function __construct(private array $data)
    {
    }

    private function val(string $f): string
    {
        $v = $this->data[$f] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    public function required(string $f, string $label): self
    {
        if ($this->val($f) === '') {
            $this->errors[$f] ??= "$label is required.";
        }
        return $this;
    }

    public function max(string $f, int $len, string $label): self
    {
        if (mb_strlen($this->val($f)) > $len) {
            $this->errors[$f] ??= "$label must be at most $len characters.";
        }
        return $this;
    }

    public function email(string $f, string $label): self
    {
        $v = $this->val($f);
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$f] ??= "$label must be a valid email address.";
        }
        return $this;
    }

    public function ip(string $f, string $label): self
    {
        $v = $this->val($f);
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_IP)) {
            $this->errors[$f] ??= "$label must be a valid IPv4 or IPv6 address.";
        }
        return $this;
    }

    public function host(string $f, string $label): self
    {
        $v = $this->val($f);
        if ($v !== '' && !self::isHost($v)) {
            $this->errors[$f] ??= "$label must be a valid hostname or IP address.";
        }
        return $this;
    }

    public function in(string $f, array $allowed, string $label): self
    {
        if (!in_array($this->val($f), $allowed, true)) {
            $this->errors[$f] ??= "$label has an invalid value.";
        }
        return $this;
    }

    public function intRange(string $f, int $min, int $max, string $label): self
    {
        $v = $this->val($f);
        if ($v !== '' && (!ctype_digit($v) || (int) $v < $min || (int) $v > $max)) {
            $this->errors[$f] ??= "$label must be a whole number between $min and $max.";
        }
        return $this;
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    public static function isHost(string $v): bool
    {
        if (filter_var($v, FILTER_VALIDATE_IP)) {
            return true;
        }
        return strlen($v) <= 253
            && preg_match('/^(?=.{1,253}$)([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(\.[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\.?$/', $v) === 1;
    }
}
