<?php
use InfraPilot\Core\Auth;
use InfraPilot\Monitoring\CheckRunner;

$d = $device;
$canEdit = Auth::can('operator');
$cpuSeries = array_map(static fn ($m) => [$m['created_at'], $m['cpu_percent']], $metrics);
$memSeries = array_map(static fn ($m) => [$m['created_at'], $m['mem_percent']], $metrics);
$heartbeatAge = $agent && $agent['last_heartbeat_at'] ? time() - strtotime($agent['last_heartbeat_at'] . ' UTC') : null;
$server = $serverUrl ?: 'https://your-infrapilot-server';
?>
<section class="toolbar">
  <?= status_badge($d['status']) ?>
  <span class="muted small">since <?= e(time_ago($d['status_changed_at'])) ?> · last seen <?= e(time_ago($d['last_seen_at'])) ?></span>
  <span class="grow"></span>
  <?php if ($canEdit): ?>
    <form method="post" action="<?= e(url('/devices/' . $d['id'] . '/run-checks')) ?>" class="inline"><?= csrf_field() ?><button class="btn ghost"><?= icon('play') ?> Run checks now</button></form>
    <a class="btn ghost" href="<?= e(url('/devices/' . $d['id'] . '/edit')) ?>">Edit</a>
    <form method="post" action="<?= e(url('/devices/' . $d['id'] . '/delete')) ?>" class="inline" data-confirm="Delete “<?= e($d['name']) ?>” and all of its checks, metrics and alert history? This cannot be undone."><?= csrf_field() ?><button class="btn danger">Delete</button></form>
  <?php endif; ?>
</section>

<section class="grid g-3">
  <div class="panel">
    <div class="panel-h"><h2>Details</h2></div>
    <div class="panel-b">
      <dl class="kv">
        <dt>Type</dt><dd><?= e(type_label($d['device_type'])) ?></dd>
        <dt>IP address</dt><dd class="mono"><?= e($d['ip_address'] ?? '—') ?></dd>
        <dt>Hostname</dt><dd class="mono"><?= e($facts['hostname'] ?? $d['hostname'] ?? '—') ?></dd>
        <dt>Operating system</dt><dd><?= e($facts['os_name'] ?? $d['os'] ?? '—') ?></dd>
        <?php if (!empty($facts['kernel'])): ?><dt>Kernel / build</dt><dd class="mono small"><?= e($facts['kernel']) ?></dd><?php endif; ?>
        <dt>Location</dt><dd><?= e($d['location'] ?? '—') ?></dd>
        <dt>Department</dt><dd><?= e($d['department'] ?? '—') ?></dd>
        <dt>Group / tags</dt><dd><?= e($d['device_group'] ?? '') ?> <?php foreach (array_filter(array_map('trim', explode(',', (string) $d['tags']))) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?></dd>
        <?php if ($d['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($d['notes'])) ?></dd><?php endif; ?>
        <?php if ((int) $d['monitoring_enabled'] !== 1): ?><dt>Monitoring</dt><dd><?= status_badge('paused') ?></dd><?php endif; ?>
      </dl>
    </div>
  </div>
  <div class="panel">
    <div class="panel-h"><h2>Availability</h2></div>
    <div class="panel-b">
      <div class="uptime-strip">
        <?php foreach ($uptime as $label => $v): ?><div><strong><?= e(fmt_pct($v)) ?></strong><small><?= e($label) ?></small></div><?php endforeach; ?>
      </div>
      <hr class="sep">
      <p class="metric-row"><span>CPU</span><?= pct_bar($latest && $latest['cpu_percent'] !== null ? (float) $latest['cpu_percent'] : null, 'cpu') ?></p>
      <p class="metric-row"><span>Memory</span><?= pct_bar($latest && $latest['mem_percent'] !== null ? (float) $latest['mem_percent'] : null, 'mem') ?></p>
      <p class="hint">
        <?php if ($latest): ?>Uptime <?= e(format_duration($latest['uptime_seconds'] !== null ? (int) $latest['uptime_seconds'] : null)) ?><?= $latest['mem_total_mb'] ? ' · ' . e(number_format($latest['mem_total_mb'] / 1024, 1)) . ' GB RAM' : '' ?><?= !empty($facts['cpu_cores']) ? ' · ' . e($facts['cpu_cores']) . ' cores' : '' ?> · reported <?= e(time_ago($latest['created_at'])) ?>
        <?php else: ?>CPU, memory and uptime appear once a monitoring agent reports.<?php endif; ?>
      </p>
    </div>
  </div>
  <div class="panel" id="agent">
    <div class="panel-h"><h2>Monitoring agent</h2>
      <?php if ($agent): ?><div class="actions"><?= $agent['last_heartbeat_at'] === null ? status_badge('unknown') : ($heartbeatAge !== null && $heartbeatAge > max(300, 3 * (int) $agent['report_interval']) ? status_badge('down') : status_badge('up')) ?></div><?php endif; ?>
    </div>
    <div class="panel-b">
      <?php if ($newToken): ?>
        <p><strong>Agent token — copy it now, it won't be shown again:</strong></p>
        <div class="secret-box"><code id="agent-token"><?= e($newToken) ?></code><button class="btn sm ghost" data-copy="#agent-token" type="button">Copy</button></div>
        <p class="hint">Linux (as root):</p>
        <pre class="code" id="cmd-linux">curl -fsSL -o /usr/local/bin/infrapilot-agent.sh <?= e($server) ?>/agents/linux  # or copy agents/linux from the repo
chmod 700 /usr/local/bin/infrapilot-agent.sh
/usr/local/bin/infrapilot-agent.sh install --server <?= e($server) ?> --token <?= e($newToken) ?></pre>
        <p class="hint">Windows (elevated PowerShell, script from agents/windows):</p>
        <pre class="code">.\InfraPilot-Agent.ps1 -Install -Server "<?= e($server) ?>" -Token "<?= e($newToken) ?>"</pre>
      <?php elseif ($agent): ?>
        <dl class="kv">
          <dt>Platform</dt><dd><?= e($agent['platform'] ?? 'waiting for first report') ?> <?= e($agent['agent_version'] ? 'v' . $agent['agent_version'] : '') ?></dd>
          <dt>Token</dt><dd class="mono"><?= e($agent['token_prefix']) ?>…</dd>
          <dt>Heartbeat</dt><dd><?= e(time_ago($agent['last_heartbeat_at'])) ?><?= $agent['last_ip'] ? ' from <span class="mono">' . e($agent['last_ip']) . '</span>' : '' ?></dd>
          <dt>Interval</dt><dd><?= (int) $agent['report_interval'] ?> s</dd>
        </dl>
      <?php else: ?>
        <p class="muted">Install the lightweight PowerShell (Windows) or shell (Linux) agent to collect CPU, memory, disk and uptime.</p>
      <?php endif; ?>
      <?php if ($canEdit): ?>
        <div class="toolbar mt-s">
          <form method="post" action="<?= e(url('/devices/' . $d['id'] . '/agent')) ?>" class="inline" <?= $agent ? 'data-confirm="Generate a new token? The current agent will stop being accepted until you update it with the new token."' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="interval" value="60"><button class="btn sm"><?= icon('key') ?> <?= $agent ? 'Regenerate token' : 'Generate agent token' ?></button>
          </form>
          <?php if ($agent): ?>
            <form method="post" action="<?= e(url('/devices/' . $d['id'] . '/agent/revoke')) ?>" class="inline" data-confirm="Revoke this agent token? Reports using it will be rejected."><?= csrf_field() ?><button class="btn sm ghost">Revoke</button></form>
          <?php endif; ?>
          <a class="btn sm ghost" href="<?= e(url('/agents/linux')) ?>"><?= icon('download') ?> Linux agent</a>
          <a class="btn sm ghost" href="<?= e(url('/agents/windows')) ?>"><?= icon('download') ?> Windows agent</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if ($metrics): ?>
<section class="panel">
  <div class="panel-h"><h2>CPU & memory — last 24 hours</h2><div class="actions legend"><span><i class="lg-cpu"></i>CPU</span><span><i class="lg-mem"></i>Memory</span></div></div>
  <div class="panel-b"><svg class="chart" data-chart='<?= e(json_encode(['series' => [['name' => 'CPU', 'color' => 'var(--accent-2)', 'points' => $cpuSeries], ['name' => 'Mem', 'color' => 'var(--paused)', 'points' => $memSeries]], 'yMin' => 0, 'yMax' => 100, 'unit' => '%'])) ?>'></svg></div>
</section>
<?php endif; ?>

<section class="panel" id="checks">
  <div class="panel-h"><h2>Checks</h2><div class="actions muted small">Interval & timeout in seconds</div></div>
  <?php if ($checks): ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Status</th><th>Check</th><th>Last result</th><th class="num">Response</th><th class="hide-sm">24h trend</th><th class="num hide-sm">Every</th><th class="hide-sm">Checked</th><?php if ($canEdit): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
      <?php foreach ($checks as $c): $spark = array_map(static fn ($p) => $p['response_ms'] !== null ? (float) $p['response_ms'] : null, array_slice($series[$c['id']] ?? [], -60)); ?>
      <tr>
        <td><?= (int) $c['enabled'] === 1 ? status_badge($c['last_status']) : status_badge('paused') ?></td>
        <td><span class="name"><?= e(CheckRunner::label($c)) ?></span><div class="sub"><?= e(strtoupper($c['type'])) ?><?= $c['consecutive_failures'] > 0 ? ' · ' . (int) $c['consecutive_failures'] . ' consecutive failures' : '' ?></div></td>
        <td class="small"><?= e($c['last_message'] ?? 'Not run yet') ?></td>
        <td class="num mono"><?= $c['last_response_ms'] !== null ? e($c['last_response_ms']) . ' ms' : '—' ?></td>
        <td class="spark-cell hide-sm"><svg data-spark='<?= e(json_encode($spark)) ?>'></svg></td>
        <td class="num hide-sm"><?= (int) $c['interval_seconds'] ?>s</td>
        <td class="sub hide-sm"><?= e(time_ago($c['last_checked_at'])) ?></td>
        <?php if ($canEdit): ?>
        <td><div class="row-actions">
          <form method="post" action="<?= e(url('/checks/' . $c['id'] . '/toggle')) ?>" class="inline"><?= csrf_field() ?><button class="btn sm ghost"><?= (int) $c['enabled'] === 1 ? 'Pause' : 'Resume' ?></button></form>
          <form method="post" action="<?= e(url('/checks/' . $c['id'] . '/delete')) ?>" class="inline" data-confirm="Remove this check and its history?"><?= csrf_field() ?><button class="btn sm ghost" aria-label="Delete check"><?= icon('x') ?></button></form>
        </div></td>
        <?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?>
    <div class="empty"><?= icon('pulse') ?><h3>No checks yet</h3><p>Add a ping, port, HTTP, DNS or SNMP check below to start monitoring this device.</p></div>
  <?php endif; ?>

  <?php if ($canEdit): ?>
  <div class="panel-b border-top">
    <h3>Add a check</h3>
    <form method="post" action="<?= e(url('/devices/' . $d['id'] . '/checks')) ?>" class="check-form">
      <?= csrf_field() ?>
      <div class="form-grid g-check">
        <div class="field"><label>Type</label>
          <select name="type" data-check-type>
            <option value="ping">Ping (ICMP)</option><option value="tcp">TCP port</option><option value="http">HTTP / HTTPS</option><option value="dns">DNS resolution</option>
            <option value="snmp">SNMP (beta)<?= $snmpAvailable ? '' : ' — not installed' ?></option>
          </select></div>
        <div class="field"><label>Target</label><input type="text" name="target" data-check-target placeholder="Defaults to device IP / hostname"></div>
        <div class="field" data-for="tcp"><label>Port</label><input type="number" name="port" min="1" max="65535" placeholder="3389"></div>
        <div class="field"><label>Interval (s)</label><input type="number" name="interval" value="60" min="10" max="86400"></div>
        <div class="field"><label>Timeout (s)</label><input type="number" name="timeout" value="5" min="1" max="60"></div>
        <div class="field" data-for="http"><label>Expected status</label><input type="text" name="expected_status" value="200-399"></div>
        <div class="field" data-for="http"><label>Must contain (optional)</label><input type="text" name="keyword" placeholder="OK"></div>
        <div class="field" data-for="http"><label class="check-row"><input type="checkbox" name="verify_tls" value="0"> Skip TLS certificate verification</label></div>
        <div class="field" data-for="dns"><label>Record type</label><select name="record_type"><option>A</option><option>AAAA</option></select></div>
        <div class="field" data-for="dns"><label>DNS server (optional)</label><input type="text" name="dns_server" placeholder="192.0.2.53 — blank = system resolver"></div>
        <div class="field" data-for="dns"><label>Expected IP(s) (optional)</label><input type="text" name="expected" placeholder="192.0.2.10, 192.0.2.11"></div>
        <div class="field" data-for="snmp"><label>Community</label><input type="text" name="community" value="public"></div>
        <div class="field" data-for="snmp"><label>Mode</label><select name="snmp_mode"><option value="get">Get OID (reachability)</option><option value="storage">Storage volumes (NAS/hosts)</option></select></div>
        <div class="field" data-for="snmp"><label>OID</label><input type="text" name="oid" placeholder="1.3.6.1.2.1.1.3.0 (sysUpTime)"></div>
      </div>
      <div class="form-actions"><button class="btn"><?= icon('plus') ?> Add check</button></div>
    </form>
  </div>
  <?php endif; ?>
</section>

<section class="grid g-2">
  <div class="panel">
    <div class="panel-h"><h2>Storage</h2></div>
    <?php if ($disks): ?>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Volume</th><th>Used</th><th class="num">Free</th><th class="num">Size</th><th class="hide-sm">Source</th></tr></thead>
        <tbody><?php foreach ($disks as $k): ?>
          <tr><td class="mono"><?= e($k['mount']) ?></td><td><?= pct_bar((float) $k['used_percent'], 'disk') ?></td>
            <td class="num"><?= e(number_format((float) $k['total_gb'] - (float) $k['used_gb'], 1)) ?> GB</td><td class="num"><?= e(number_format((float) $k['total_gb'], 1)) ?> GB</td>
            <td class="sub hide-sm"><?= e($k['source']) ?> · <?= e(time_ago($k['updated_at'])) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php else: ?>
      <div class="empty"><?= icon('disk') ?><h3>No storage data</h3><p>Disk usage is collected by the agent or by an SNMP check in “Storage volumes” mode.</p></div>
    <?php endif; ?>
    <?php if ($backups): ?>
      <div class="panel-b border-top"><h3>Backup jobs</h3></div>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Job</th><th>Result</th><th>Last run</th><th class="num">Size</th></tr></thead>
        <tbody><?php foreach ($backups as $b): ?>
          <tr><td class="name"><?= e($b['name']) ?><div class="sub"><?= e($b['last_message'] ?? '') ?></div></td>
            <td><?= status_badge(['success' => 'up', 'warning' => 'warning', 'failed' => 'down'][$b['last_status']] ?? 'unknown') ?></td>
            <td class="sub"><?= e(fmt_time($b['last_run_at'])) ?> (every <?= (int) $b['expected_every_hours'] ?>h)</td>
            <td class="num"><?= $b['last_size_mb'] !== null ? e(number_format((float) $b['last_size_mb'], 0)) . ' MB' : '—' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </div>
  <div class="panel">
    <div class="panel-h"><h2>Alert history</h2><div class="actions"><a class="small" href="<?= e(url('/alerts?status=all&q=' . urlencode($d['name']))) ?>">All alerts</a></div></div>
    <?php if ($alerts): ?>
      <ul class="list"><?php foreach ($alerts as $a): ?>
        <li><?= severity_badge($a['severity']) ?><span class="l-main"><strong><?= e($a['title']) ?></strong><small><?= e(fmt_time($a['created_at'])) ?> · <?= e($a['status']) ?><?= $a['resolved_at'] ? ' after ' . e(format_duration(strtotime($a['resolved_at']) - strtotime($a['created_at']))) : '' ?></small></span></li>
      <?php endforeach; ?></ul>
    <?php else: ?>
      <div class="empty"><?= icon('check') ?><h3>No alerts</h3><p>This device has not raised any alerts.</p></div>
    <?php endif; ?>
  </div>
</section>

<?php foreach ($checks as $c): if (empty($series[$c['id']])) { continue; } ?>
<section class="panel">
  <div class="panel-h"><h2><?= e(CheckRunner::label($c)) ?> — response time (24h)</h2><div class="actions muted small">red dots = failures</div></div>
  <div class="panel-b"><svg class="chart sm" data-chart='<?= e(json_encode(['series' => [['name' => 'ms', 'color' => 'var(--accent-2)', 'fill' => true, 'points' => array_map(static fn ($p) => [$p['t'], $p['response_ms'], $p['status']], $series[$c['id']])]], 'unit' => 'ms'])) ?>'></svg></div>
</section>
<?php endforeach; ?>
