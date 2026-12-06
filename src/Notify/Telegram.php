<?php

declare(strict_types=1);

namespace InfraPilot\Notify;

use InfraPilot\Core\Settings;

/** Telegram Bot API notifications (optional). Recipients are chat IDs. */
class Telegram
{
    public function __construct(private string $botToken, private string $apiBase = 'https://api.telegram.org')
    {
    }

    public static function fromSettings(): self
    {
        return new self((string) Settings::get('telegram_bot_token'));
    }

    public function send(string $chatId, string $text): void
    {
        if ($this->botToken === '') {
            throw new \RuntimeException('Telegram bot token is not configured.');
        }
        if (!preg_match('/^-?\d{3,20}$|^@[A-Za-z0-9_]{5,64}$/', $chatId)) {
            throw new \RuntimeException('Invalid Telegram chat ID');
        }
        $ch = curl_init($this->apiBase . '/bot' . $this->botToken . '/sendMessage');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4000), 'disable_web_page_preview' => 'true']),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($resp === false || $code !== 200) {
            $desc = is_string($resp) ? (json_decode($resp, true)['description'] ?? '') : curl_error($ch);
            throw new \RuntimeException('Telegram API error ' . $code . ($desc ? ": $desc" : ''));
        }
    }
}
