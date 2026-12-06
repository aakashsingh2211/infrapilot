<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;
use InfraPilot\Core\Response;
use InfraPilot\Core\Session;
use InfraPilot\Core\Settings;
use InfraPilot\Core\Validator;
use InfraPilot\Notify\Mailer;
use InfraPilot\Services\Maintenance;

final class SettingsController extends Controller
{
    /** section => [field => [label, validation]] */
    private const SECTIONS = [
        'general' => ['org_name' => 'text', 'timezone' => 'timezone'],
        'monitoring' => [
            'default_check_interval' => 'int:10:86400', 'failure_threshold' => 'int:1:10', 'agent_offline_after' => 'int:60:86400',
            'http_slow_ms' => 'int:100:60000',
        ],
        'thresholds' => [
            'cpu_warning' => 'int:1:100', 'cpu_critical' => 'int:1:100', 'mem_warning' => 'int:1:100', 'mem_critical' => 'int:1:100',
            'disk_warning' => 'int:1:100', 'disk_critical' => 'int:1:100',
        ],
        'email' => [
            'smtp_host' => 'host', 'smtp_port' => 'int:1:65535', 'smtp_encryption' => 'in:tls,ssl,none', 'smtp_username' => 'text',
            'smtp_password' => 'secret', 'smtp_from_email' => 'email', 'smtp_from_name' => 'text', 'telegram_bot_token' => 'secret',
            'email_subject_template' => 'text', 'email_body_template' => 'textarea', 'daily_report_recipients' => 'emails',
        ],
        'api' => ['api_enabled' => 'bool', 'api_rate_limit' => 'int:10:10000'],
        'retention' => ['retention_days' => 'int:1:3650', 'alert_retention_days' => 'int:7:3650', 'backup_keep' => 'int:1:365'],
    ];

    public function index(): Response
    {
        $tab = $this->req->str('tab', 'general');
        if (!isset(self::SECTIONS[$tab]) && $tab !== 'notifications') {
            $tab = 'general';
        }
        $values = Settings::all();
        foreach (Settings::SECRETS as $s) {
            $values[$s] = ($values[$s] ?? '') !== '' ? '__set__' : '';
        }
        return $this->view('settings/index', [
            'title' => 'Settings',
            'tab' => $tab,
            'values' => $values,
            'rules' => Database::all('SELECT * FROM notification_rules ORDER BY name'),
            'log' => Database::all('SELECT n.*, a.title FROM notification_log n LEFT JOIN alerts a ON a.id = n.alert_id ORDER BY n.id DESC LIMIT 20'),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'backups' => self::listBackups(),
        ]);
    }

    public function save(): Response
    {
        $section = $this->req->str('section');
        $fields = self::SECTIONS[$section] ?? null;
        if ($fields === null) {
            return $this->redirect('/settings', 'error', 'Unknown settings section.');
        }
        $errors = [];
        $clean = [];
        foreach ($fields as $name => $rule) {
            $raw = $this->req->post[$name] ?? '';
            $val = is_string($raw) ? trim($raw) : '';
            [$kind, $a, $b] = array_pad(explode(':', $rule), 3, null);
            switch ($kind) {
                case 'int':
                    if (!ctype_digit($val) || (int) $val < (int) $a || (int) $val > (int) $b) {
                        $errors[$name] = "Must be between $a and $b.";
                    }
                    break;
                case 'timezone':
                    if (!in_array($val, \DateTimeZone::listIdentifiers(), true)) {
                        $errors[$name] = 'Choose a valid timezone.';
                    }
                    break;
                case 'host':
                    if ($val !== '' && !Validator::isHost($val)) {
                        $errors[$name] = 'Enter a valid hostname.';
                    }
                    break;
                case 'email':
                    if ($val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                        $errors[$name] = 'Enter a valid email.';
                    }
                    break;
                case 'emails':
                    foreach (array_filter(array_map('trim', preg_split('/[,;\s]+/', $val) ?: [])) as $e) {
                        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
                            $errors[$name] = "Invalid email: $e";
                        }
                    }
                    break;
                case 'in':
                    if (!in_array($val, explode(',', (string) $a), true)) {
                        $errors[$name] = 'Invalid choice.';
                    }
                    break;
                case 'bool':
                    $val = $val === '1' ? '1' : '0';
                    break;
                case 'secret':
                    if ($val === '' || $val === '__set__') {
                        if (($this->req->post[$name . '_clear'] ?? '') === '1') {
                            $clean[$name] = '';
                        }
                        continue 2; // keep existing
                    }
                    break;
                case 'textarea':
                case 'text':
                    if (mb_strlen($val) > ($kind === 'textarea' ? 4000 : 190)) {
                        $errors[$name] = 'Too long.';
                    }
                    break;
            }
            $clean[$name] = $val;
        }
        foreach (['cpu', 'mem', 'disk'] as $m) {
            if (isset($clean[$m . '_warning'], $clean[$m . '_critical']) && (int) $clean[$m . '_warning'] >= (int) $clean[$m . '_critical']) {
                $errors[$m . '_warning'] = 'Warning threshold must be lower than critical.';
            }
        }
        if ($errors) {
            Session::set('_errors', $errors);
            Session::flash('error', 'Settings not saved: ' . implode(' ', array_map(static fn ($k, $v) => "$k: $v", array_keys($errors), $errors)));
            return $this->redirect('/settings?tab=' . $section);
        }
        foreach ($clean as $k => $v) {
            Settings::set($k, $v);
        }
        Audit::log('settings.update', 'settings', null, ['section' => $section, 'fields' => array_keys($clean)]);
        return $this->redirect('/settings?tab=' . $section, 'success', 'Settings saved.');
    }

    public function testEmail(): Response
    {
        $to = $this->req->str('to') ?: (string) (Auth::user()['email'] ?? '');
        try {
            Mailer::fromSettings()->send($to, '[InfraPilot] Test email', "This is a test email from InfraPilot.\n\nIf you received it, SMTP notifications are working.\n\nOrganisation: " . Settings::get('org_name'));
            Audit::log('settings.test_email', null, null, ['to' => $to]);
            return $this->redirect('/settings?tab=email', 'success', "Test email sent to $to.");
        } catch (\Throwable $e) {
            return $this->redirect('/settings?tab=email', 'error', 'Test email failed: ' . $e->getMessage());
        }
    }

    public function storeRule(): Response
    {
        $p = $this->req->post;
        $v = new Validator($p);
        $v->required('name', 'Name')->max('name', 120, 'Name')->in('channel', ['email', 'telegram'], 'Channel')
          ->required('recipients', 'Recipients')->max('recipients', 500, 'Recipients')
          ->in('min_severity', ['info', 'warning', 'critical'], 'Minimum severity')
          ->intRange('escalate_after_minutes', 1, 10080, 'Escalate after')->max('escalate_recipients', 500, 'Escalation recipients');
        $errors = $v->errors;
        $lists = [(string) ($p['recipients'] ?? ''), (string) ($p['escalate_recipients'] ?? '')];
        foreach ($lists as $list) {
            foreach (array_filter(array_map('trim', preg_split('/[,;\s]+/', $list) ?: [])) as $r) {
                $ok = ($p['channel'] ?? '') === 'email' ? filter_var($r, FILTER_VALIDATE_EMAIL) : preg_match('/^-?\d{3,20}$|^@[A-Za-z0-9_]{5,64}$/', $r);
                if (!$ok) {
                    $errors['recipients'] = "Invalid recipient: $r";
                }
            }
        }
        if ($errors) {
            Session::flash('error', implode(' ', $errors));
            return $this->redirect('/settings?tab=notifications');
        }
        $id = Database::insert('notification_rules', [
            'name' => trim($p['name']),
            'channel' => $p['channel'],
            'recipients' => trim($p['recipients']),
            'min_severity' => $p['min_severity'],
            'notify_on_resolve' => ($p['notify_on_resolve'] ?? '0') === '1' ? 1 : 0,
            'escalate_after_minutes' => ($p['escalate_after_minutes'] ?? '') !== '' ? (int) $p['escalate_after_minutes'] : null,
            'escalate_recipients' => trim((string) ($p['escalate_recipients'] ?? '')) ?: null,
            'enabled' => 1,
            'created_at' => now_utc(),
            'updated_at' => now_utc(),
        ]);
        Audit::log('notification_rule.create', 'notification_rule', $id, ['name' => $p['name'], 'channel' => $p['channel']]);
        return $this->redirect('/settings?tab=notifications', 'success', 'Notification rule added.');
    }

    public function deleteRule(int $id): Response
    {
        Database::run('DELETE FROM notification_rules WHERE id = ?', [$id]);
        Audit::log('notification_rule.delete', 'notification_rule', $id);
        return $this->redirect('/settings?tab=notifications', 'success', 'Rule deleted.');
    }

    public function purge(): Response
    {
        $out = (new Maintenance(new AlertEngine()))->purge(true);
        Audit::log('retention.purge', null, null, $out);
        return $this->redirect('/settings?tab=retention', 'success', 'Purged ' . array_sum($out) . ' old records.');
    }

    public static function listBackups(): array
    {
        $dir = \InfraPilot\Services\BackupService::dir();
        $files = glob($dir . '/infrapilot-*.sql.gz') ?: [];
        rsort($files);
        return array_map(static fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'time' => gmdate('Y-m-d H:i:s', (int) filemtime($f))], $files);
    }
}
