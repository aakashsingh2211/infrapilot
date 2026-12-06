<?php

declare(strict_types=1);

namespace InfraPilot\Notify;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;

/** Routes alert events to email / Telegram according to notification rules. */
class Notifier
{
    public function __construct(private ?Mailer $mailer = null, private ?Telegram $telegram = null)
    {
    }

    public function dispatch(array $alert, string $event): void
    {
        if ($alert === []) {
            return;
        }
        $rules = Database::all('SELECT * FROM notification_rules WHERE enabled = 1');
        foreach ($rules as $rule) {
            if (AlertEngine::SEVERITY_RANK[$alert['severity']] < AlertEngine::SEVERITY_RANK[$rule['min_severity']]) {
                continue;
            }
            if ($event === 'resolved' && (int) $rule['notify_on_resolve'] !== 1) {
                continue;
            }
            $this->sendForRule($rule, $alert, $event, false);
        }
    }

    public function sendForRule(array $rule, array $alert, string $event, bool $escalation): void
    {
        $list = $escalation ? (string) $rule['escalate_recipients'] : (string) $rule['recipients'];
        $recipients = array_filter(array_map('trim', preg_split('/[,;\s]+/', $list) ?: []));
        [$subject, $body] = self::render($alert, $event);
        foreach ($recipients as $to) {
            $error = null;
            try {
                if ($rule['channel'] === 'email') {
                    ($this->mailer ??= Mailer::fromSettings())->send($to, $subject, $body);
                } else {
                    ($this->telegram ??= Telegram::fromSettings())->send($to, $subject . "\n\n" . $body);
                }
            } catch (\Throwable $e) {
                $error = substr($e->getMessage(), 0, 250);
            }
            Database::insert('notification_log', [
                'alert_id' => $alert['id'] ?? null,
                'channel' => $rule['channel'],
                'recipient' => substr($to, 0, 190),
                'event' => $event,
                'success' => $error === null ? 1 : 0,
                'error' => $error,
                'created_at' => now_utc(),
            ]);
        }
    }

    /** Render subject/body from the configurable templates. @return array{0:string,1:string} */
    public static function render(array $alert, string $event): array
    {
        $vars = [
            '{event}' => match ($event) {
                'resolved' => 'RESOLVED',
                'escalated' => 'ESCALATED',
                default => 'ALERT',
            },
            '{title}' => (string) ($alert['title'] ?? ''),
            '{severity}' => strtoupper((string) ($alert['severity'] ?? '')),
            '{device}' => (string) ($alert['device_name'] ?? '—'),
            '{message}' => (string) ($alert['message'] ?? ''),
            '{time}' => fmt_time($alert['created_at'] ?? null, 'Y-m-d H:i T'),
            '{org}' => (string) Settings::get('org_name'),
            '{type}' => (string) ($alert['type'] ?? ''),
        ];
        $subject = strtr((string) Settings::get('email_subject_template'), $vars);
        if ($event === 'resolved') {
            $subject = '[RESOLVED] ' . preg_replace('/^\[InfraPilot\]\s*/', '[InfraPilot] ', $subject);
        }
        $body = strtr((string) Settings::get('email_body_template'), $vars);
        return [str_replace(["\r", "\n"], ' ', $subject), $body];
    }
}
