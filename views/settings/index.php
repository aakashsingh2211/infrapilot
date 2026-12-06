<?php
$v = $values;
$tabs = ['general' => 'General', 'monitoring' => 'Monitoring', 'thresholds' => 'Thresholds', 'email' => 'Email & Telegram', 'notifications' => 'Notification rules', 'api' => 'API', 'retention' => 'Data & backups'];
$num = static fn (string $name, string $label, string $hint = '', int $min = 0, int $max = 100000) =>
    '<div class="field"><label for="' . e($name) . '">' . e($label) . '</label><input type="number" id="' . e($name) . '" name="' . e($name) . '" value="' . e($v[$name] ?? '') . '" min="' . $min . '" max="' . $max . '" required>' . ($hint ? '<p class="hint">' . e($hint) . '</p>' : '') . field_error($errors, $name) . '</div>';
$open = static fn (string $section) => '<form method="post" action="' . e(url('/settings')) . '">' . csrf_field() . '<input type="hidden" name="section" value="' . e($section) . '">';
$close = '<div class="form-actions"><button class="btn">Save settings</button></div></form>';
?>
<nav class="tabs">
  <?php foreach ($tabs as $k => $label): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e(url('/settings?tab=' . $k)) ?>"><?= e($label) ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'general'): ?>
<section class="panel"><div class="panel-h"><h2>Organisation</h2></div><div class="panel-b">
  <?= $open('general') ?>
  <div class="form-grid">
    <div class="field"><label>Organisation name</label><input type="text" name="org_name" value="<?= e($v['org_name']) ?>" required maxlength="120"></div>
    <div class="field"><label>Timezone</label><select name="timezone"><?php foreach ($timezones as $tz): ?><option <?= $tz === $v['timezone'] ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select><p class="hint">All data is stored in UTC and displayed in this timezone.</p></div>
  </div>
  <?= $close ?>
</div></section>

<?php elseif ($tab === 'monitoring'): ?>
<section class="panel"><div class="panel-h"><h2>Monitoring engine</h2></div><div class="panel-b">
  <?= $open('monitoring') ?>
  <div class="form-grid">
    <?= $num('default_check_interval', 'Default check interval (seconds)', 'Used for new checks and CSV imports. Minimum 10.', 10, 86400) ?>
    <?= $num('failure_threshold', 'Consecutive failures before alerting', 'Avoids alerts for a single dropped packet.', 1, 10) ?>
    <?= $num('agent_offline_after', 'Agent offline after (seconds)', 'Raise “agent disconnected” when no report for this long (min. 3× report interval).', 60, 86400) ?>
    <?= $num('http_slow_ms', 'Slow HTTP response warning (ms)', '', 100, 60000) ?>
  </div>
  <?= $close ?>
  <p class="hint">The scheduler <code>php bin/monitor.php</code> must run every minute (cron, systemd timer, Windows Task Scheduler, or the Docker <code>scheduler</code> service).</p>
</div></section>

<?php elseif ($tab === 'thresholds'): ?>
<section class="panel"><div class="panel-h"><h2>Alert thresholds (%)</h2></div><div class="panel-b">
  <?= $open('thresholds') ?>
  <div class="form-grid">
    <?= $num('cpu_warning', 'CPU warning', '', 1, 100) ?><?= $num('cpu_critical', 'CPU critical', '', 1, 100) ?>
    <?= $num('mem_warning', 'Memory warning', '', 1, 100) ?><?= $num('mem_critical', 'Memory critical', '', 1, 100) ?>
    <?= $num('disk_warning', 'Disk usage warning', 'Applies to agent and SNMP storage volumes.', 1, 100) ?><?= $num('disk_critical', 'Disk usage critical', '', 1, 100) ?>
  </div>
  <?= $close ?>
</div></section>

<?php elseif ($tab === 'email'): ?>
<section class="panel"><div class="panel-h"><h2>SMTP email</h2></div><div class="panel-b">
  <?= $open('email') ?>
  <div class="form-grid">
    <div class="field"><label>SMTP host</label><input type="text" name="smtp_host" value="<?= e($v['smtp_host']) ?>" placeholder="smtp.example.com"></div>
    <div class="field"><label>Port</label><input type="number" name="smtp_port" value="<?= e($v['smtp_port']) ?>" min="1" max="65535"></div>
    <div class="field"><label>Encryption</label><select name="smtp_encryption"><?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None (internal relay, 25)'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $v['smtp_encryption'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Username</label><input type="text" name="smtp_username" value="<?= e($v['smtp_username']) ?>" autocomplete="off"></div>
    <div class="field"><label>Password</label><input type="password" name="smtp_password" value="" placeholder="<?= $v['smtp_password'] === '__set__' ? '•••••••• (saved — leave blank to keep)' : 'not set' ?>" autocomplete="new-password">
      <?php if ($v['smtp_password'] === '__set__'): ?><label class="check-row small"><input type="checkbox" name="smtp_password_clear" value="1"> Clear saved password</label><?php endif; ?>
      <p class="hint">Stored encrypted (AES-256-GCM) with the APP_KEY from .env.</p></div>
    <div class="field"><label>From email</label><input type="email" name="smtp_from_email" value="<?= e($v['smtp_from_email']) ?>" placeholder="infrapilot@example.com"></div>
    <div class="field"><label>From name</label><input type="text" name="smtp_from_name" value="<?= e($v['smtp_from_name']) ?>"></div>
    <div class="field"><label>Daily summary recipients</label><input type="text" name="daily_report_recipients" value="<?= e($v['daily_report_recipients']) ?>" placeholder="it-team@example.com"><p class="hint">Sent by <code>bin/report.php daily</code> (schedule it once a day).</p></div>
    <div class="field full"><label>Telegram bot token (optional)</label><input type="password" name="telegram_bot_token" value="" placeholder="<?= $v['telegram_bot_token'] === '__set__' ? '•••••••• (saved — leave blank to keep)' : '123456:ABC… from @BotFather' ?>" autocomplete="off">
      <?php if ($v['telegram_bot_token'] === '__set__'): ?><label class="check-row small"><input type="checkbox" name="telegram_bot_token_clear" value="1"> Clear saved token</label><?php endif; ?></div>
    <div class="field full"><label>Subject template</label><input type="text" name="email_subject_template" value="<?= e($v['email_subject_template']) ?>"></div>
    <div class="field full"><label>Body template</label><textarea name="email_body_template"><?= e($v['email_body_template']) ?></textarea>
      <p class="hint">Placeholders: <code>{event}</code> <code>{title}</code> <code>{severity}</code> <code>{device}</code> <code>{message}</code> <code>{time}</code> <code>{org}</code> <code>{type}</code></p></div>
  </div>
  <?= $close ?>
  <hr class="sep">
  <form method="post" action="<?= e(url('/settings/test-email')) ?>" class="toolbar"><?= csrf_field() ?><input type="email" name="to" placeholder="Send test to (default: your email)" class="w-auto"><button class="btn ghost">Send test email</button></form>
</div></section>

<?php elseif ($tab === 'notifications'): ?>
<section class="panel"><div class="panel-h"><h2>Notification rules</h2><div class="actions muted small">Each alert is sent through every enabled rule whose minimum severity it meets.</div></div>
  <?php if ($rules): ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Rule</th><th>Channel</th><th>Recipients</th><th>Min. severity</th><th class="hide-sm">Escalation</th><th></th></tr></thead>
    <tbody><?php foreach ($rules as $r): ?>
      <tr><td class="name"><?= e($r['name']) ?><div class="sub"><?= (int) $r['notify_on_resolve'] ? 'also notifies on resolve' : 'trigger only' ?></div></td><td><?= e(ucfirst($r['channel'])) ?></td>
        <td class="small mono"><?= e($r['recipients']) ?></td><td><?= severity_badge($r['min_severity']) ?></td>
        <td class="small hide-sm"><?= $r['escalate_after_minutes'] ? 'after ' . (int) $r['escalate_after_minutes'] . ' min unacknowledged → <span class="mono">' . e($r['escalate_recipients']) . '</span>' : '—' ?></td>
        <td><div class="row-actions"><form method="post" action="<?= e(url('/settings/rules/' . $r['id'] . '/delete')) ?>" data-confirm="Delete rule “<?= e($r['name']) ?>”?"><?= csrf_field() ?><button class="btn sm ghost" aria-label="Delete rule"><?= icon('x') ?></button></form></div></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php else: ?>
    <div class="empty"><?= icon('alert') ?><h3>No notification rules</h3><p>Alerts are still recorded on the dashboard. Add a rule to email or message your team.</p></div>
  <?php endif; ?>
  <div class="panel-b border-top">
    <h3>Add rule</h3>
    <form method="post" action="<?= e(url('/settings/rules')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field"><label>Name</label><input type="text" name="name" required placeholder="IT team — critical"></div>
        <div class="field"><label>Channel</label><select name="channel"><option value="email">Email</option><option value="telegram">Telegram</option></select></div>
        <div class="field"><label>Recipients</label><input type="text" name="recipients" required placeholder="ops@example.com, oncall@example.com — or Telegram chat IDs"></div>
        <div class="field"><label>Minimum severity</label><select name="min_severity"><option value="critical">Critical</option><option value="warning" selected>Warning</option><option value="info">Info</option></select></div>
        <div class="field"><label>Escalate after (minutes, optional)</label><input type="number" name="escalate_after_minutes" min="1" max="10080" placeholder="30"></div>
        <div class="field"><label>Escalation recipients</label><input type="text" name="escalate_recipients" placeholder="it-manager@example.com"></div>
        <div class="field full"><label class="check-row"><input type="checkbox" name="notify_on_resolve" value="1" checked> Also notify when the alert resolves</label></div>
      </div>
      <div class="form-actions"><button class="btn"><?= icon('plus') ?> Add rule</button></div>
    </form>
  </div>
</section>
<section class="panel"><div class="panel-h"><h2>Recent deliveries</h2></div>
  <?php if ($log): ?>
  <div class="table-wrap"><table class="t"><thead><tr><th>Time</th><th>Channel</th><th>Recipient</th><th>Event</th><th>Alert</th><th>Result</th></tr></thead><tbody>
    <?php foreach ($log as $l): ?><tr><td class="sub"><?= e(fmt_time($l['created_at'], 'Y-m-d H:i:s')) ?></td><td><?= e($l['channel']) ?></td><td class="mono small"><?= e($l['recipient']) ?></td><td><?= e($l['event']) ?></td><td class="small"><?= e($l['title'] ?? '—') ?></td>
      <td><?= (int) $l['success'] ? '<span class="badge st-up"><i class="dot"></i>Sent</span>' : '<span class="badge st-down"><i class="dot"></i>Failed</span><div class="sub">' . e($l['error']) . '</div>' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><div class="empty"><p>No notifications sent yet.</p></div><?php endif; ?>
</section>

<?php elseif ($tab === 'api'): ?>
<section class="panel"><div class="panel-h"><h2>REST API</h2></div><div class="panel-b">
  <?= $open('api') ?>
  <div class="form-grid">
    <div class="field"><label>API access</label><select name="api_enabled"><option value="1" <?= $v['api_enabled'] === '1' ? 'selected' : '' ?>>Enabled</option><option value="0" <?= $v['api_enabled'] !== '1' ? 'selected' : '' ?>>Disabled (agents still work)</option></select></div>
    <?= $num('api_rate_limit', 'Requests per minute per token', '', 10, 10000) ?>
  </div>
  <?= $close ?>
  <p class="hint">Users create personal tokens under <a href="<?= e(url('/account')) ?>">My account</a>. Endpoints are documented in <code>docs/api.md</code>.</p>
</div></section>

<?php elseif ($tab === 'retention'): ?>
<section class="panel"><div class="panel-h"><h2>Data retention</h2></div><div class="panel-b">
  <?= $open('retention') ?>
  <div class="form-grid">
    <?= $num('retention_days', 'Keep check results & metrics (days)', 'Raw samples older than this are deleted hourly.', 1, 3650) ?>
    <?= $num('alert_retention_days', 'Keep resolved alerts & login history (days)', '', 7, 3650) ?>
    <?= $num('backup_keep', 'Database backups to keep', 'Older backup files are rotated out automatically.', 1, 365) ?>
  </div>
  <?= $close ?>
  <form method="post" action="<?= e(url('/settings/purge')) ?>" data-confirm="Delete all data older than the retention windows now?" class="mt-s"><?= csrf_field() ?><button class="btn ghost">Purge old data now</button></form>
</div></section>
<section class="panel"><div class="panel-h"><h2>Database backups</h2><div class="actions muted small">Create with <code>php bin/backup.php</code> · restore with <code>php bin/restore.php FILE</code></div></div>
  <?php if ($backups): ?>
    <table class="t"><thead><tr><th>File</th><th class="num">Size</th><th>Created (UTC)</th></tr></thead><tbody>
      <?php foreach ($backups as $b): ?><tr><td class="mono"><?= e($b['name']) ?></td><td class="num"><?= e(number_format($b['size'] / 1024, 0)) ?> KB</td><td class="sub"><?= e($b['time']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
  <?php else: ?><div class="empty"><?= icon('disk') ?><h3>No backups yet</h3><p>Schedule <code>php bin/backup.php</code> daily. Files are written to <code>storage/backups</code>, outside the web root. Copy them off-server.</p></div><?php endif; ?>
</section>
<?php endif; ?>
