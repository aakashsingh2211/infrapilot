<?php
$c = $counts;
$total = max(1, $c['total'] ?? 0);
$hourAvail = array_map(static fn ($h) => [$h['hour'], $h['availability']], $hourly);
$hourMs = array_map(static fn ($h) => [$h['hour'], $h['avg_ms']], $hourly);
?>
<div data-autorefresh="60"></div>

<?php if (($c['total'] ?? 0) === 0): ?>
  <section class="panel">
    <div class="empty">
      <?= icon('server') ?>
      <h3>Welcome to InfraPilot</h3>
      <p>Add your first device, attach ping/HTTP/port checks or install a monitoring agent, and this dashboard comes to life. Make sure the monitoring scheduler (<code>bin/monitor.php</code>) runs every minute.</p>
      <?php if (InfraPilot\Core\Auth::can('operator')): ?>
        <a class="btn" href="<?= e(url('/devices/create')) ?>"><?= icon('plus') ?> Add a device</a>
        <a class="btn ghost" href="<?= e(url('/devices')) ?>"><?= icon('upload') ?> Import from CSV</a>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<section class="grid g-4">
  <div class="panel kpi k-info">
    <div class="k-label"><?= icon('devices') ?> Monitored devices</div>
    <div class="k-value"><?= (int) $c['total'] ?></div>
    <div class="k-sub"><b><?= (int) $check_count ?></b> active checks</div>
    <div class="fleet-bar" title="Online / warning / offline / other">
      <span class="f-up" data-w="<?= e(($c['up'] ?? 0) / $total * 100) ?>"></span><span class="f-warning" data-w="<?= e(($c['warning'] ?? 0) / $total * 100) ?>"></span><span class="f-down" data-w="<?= e(($c['down'] ?? 0) / $total * 100) ?>"></span><span class="f-other" data-w="<?= e(($c['other'] ?? 0) / $total * 100) ?>"></span>
    </div>
  </div>
  <div class="panel kpi <?= ($c['down'] ?? 0) > 0 ? 'k-down' : 'k-up' ?>">
    <div class="k-label"><?= icon('pulse') ?> Online / Offline</div>
    <div class="k-value"><?= (int) $c['up'] ?> <span class="muted">/</span> <?= (int) $c['down'] ?></div>
    <div class="k-sub"><b><?= (int) $c['warning'] ?></b> warning · <b><?= (int) $c['other'] ?></b> unknown or paused</div>
  </div>
  <div class="panel kpi <?= ($alerts['critical'] ?? 0) > 0 ? 'k-down' : 'k-up' ?>">
    <div class="k-label"><?= icon('alert') ?> Critical alerts</div>
    <div class="k-value"><?= (int) ($alerts['critical'] ?? 0) ?></div>
    <div class="k-sub"><b><?= (int) ($alerts['total'] ?? 0) ?></b> active · <a href="<?= e(url('/alerts')) ?>">view alerts</a></div>
  </div>
  <div class="panel kpi <?= $availability !== null && $availability < 99 ? 'k-warn' : 'k-up' ?>">
    <div class="k-label"><?= icon('shield') ?> Availability (24h)</div>
    <div class="k-value"><?= e(fmt_pct($availability)) ?></div>
    <div class="k-sub">Network reachability <b><?= e(fmt_pct($net_availability)) ?></b></div>
  </div>
</section>

<section class="grid g-2-1">
  <div class="panel">
    <div class="panel-h"><h2>Availability & response time — last 24 hours</h2>
      <div class="actions legend"><span><i class="lg-up"></i>Availability %</span><span><i class="lg-ms"></i>Avg response (ms)</span></div>
    </div>
    <div class="panel-b">
      <svg class="chart" data-chart='<?= e(json_encode(['series' => [['name' => 'Availability', 'color' => 'var(--up)', 'fill' => true, 'points' => $hourAvail]], 'yMin' => 0, 'yMax' => 100, 'unit' => '%', 'empty' => 'No check results in the last 24 hours'])) ?>'></svg>
      <svg class="chart sm" data-chart='<?= e(json_encode(['series' => [['name' => 'Response', 'color' => 'var(--accent-2)', 'points' => $hourMs]], 'unit' => 'ms', 'empty' => 'No response-time data yet'])) ?>'></svg>
    </div>
  </div>
  <div class="panel">
    <div class="panel-h"><h2>Device health</h2></div>
    <div class="panel-b">
      <div class="donut-wrap">
        <svg class="donut" data-donut='<?= e(json_encode(['center' => (string) ($c['total'] ?? 0), 'label' => 'devices', 'parts' => [
            ['v' => $c['up'] ?? 0, 'c' => 'var(--up)'], ['v' => $c['warning'] ?? 0, 'c' => 'var(--warn)'],
            ['v' => $c['down'] ?? 0, 'c' => 'var(--down)'], ['v' => $c['other'] ?? 0, 'c' => 'var(--unknown)']]])) ?>'></svg>
        <ul class="list compact">
          <li><?= status_badge('up') ?><span class="l-main"></span><strong><?= (int) $c['up'] ?></strong></li>
          <li><?= status_badge('warning') ?><span class="l-main"></span><strong><?= (int) $c['warning'] ?></strong></li>
          <li><?= status_badge('down') ?><span class="l-main"></span><strong><?= (int) $c['down'] ?></strong></li>
          <li><?= status_badge('unknown') ?><span class="l-main"></span><strong><?= (int) $c['other'] ?></strong></li>
        </ul>
      </div>
      <hr class="sep">
      <div class="k-label"><?= icon('cpu') ?> Fleet CPU / memory (agents)</div>
      <p class="metric-row"><span>CPU</span><?= pct_bar($cpu_avg, 'cpu') ?></p>
      <p class="metric-row"><span>Memory</span><?= pct_bar($mem_avg, 'mem') ?></p>
      <p class="metric-row"><span>Disk</span><?= pct_bar(isset($disk['pct']) ? (float) $disk['pct'] : null, 'disk') ?></p>
      <?php if (!empty($disk['total'])): ?><p class="hint"><?= e(number_format((float) $disk['used'])) ?> GB used of <?= e(number_format((float) $disk['total'])) ?> GB monitored storage</p><?php endif; ?>
    </div>
  </div>
</section>

<section class="grid g-3">
  <div class="panel">
    <div class="panel-h"><h2>Needs attention</h2><div class="actions"><a class="small" href="<?= e(url('/devices?status=down')) ?>">All offline</a></div></div>
    <?php if (!$problems): ?>
      <div class="empty"><?= icon('check') ?><h3>All systems operational</h3><p>No devices are offline or degraded right now.</p></div>
    <?php else: ?>
      <ul class="list"><?php foreach ($problems as $p): ?>
        <li><span class="l-main"><a href="<?= e(url('/devices/' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a><small><?= e($p['ip_address'] ?? type_label($p['device_type'])) ?> · since <?= e(time_ago($p['status_changed_at'])) ?></small></span><?= status_badge($p['status']) ?></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
  <div class="panel">
    <div class="panel-h"><h2>Recent incidents</h2><div class="actions"><a class="small" href="<?= e(url('/alerts?status=all')) ?>">History</a></div></div>
    <?php if (!$incidents): ?>
      <div class="empty"><?= icon('alert') ?><h3>No incidents yet</h3><p>Alerts appear here when checks fail or thresholds are crossed.</p></div>
    <?php else: ?>
      <ul class="list"><?php foreach ($incidents as $i): ?>
        <li><?= severity_badge($i['severity']) ?><span class="l-main"><strong><?= e($i['title']) ?></strong><small><?= e(time_ago($i['created_at'])) ?> · <?= e($i['status']) ?></small></span></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
  <div class="panel">
    <div class="panel-h"><h2>Fullest volumes</h2><div class="actions"><a class="small" href="<?= e(url('/reports/view?type=disks')) ?>">Disk report</a></div></div>
    <?php if (!$full_disks): ?>
      <div class="empty"><?= icon('disk') ?><h3>No storage data</h3><p>Install the Windows/Linux agent or add an SNMP storage check to a NAS.</p></div>
    <?php else: ?>
      <ul class="list"><?php foreach ($full_disks as $d): ?>
        <li><span class="l-main"><strong><?= e($d['device_name']) ?> <span class="muted mono"><?= e($d['mount']) ?></span></strong><small><?= e(number_format((float) $d['total_gb'] - (float) $d['used_gb'], 1)) ?> GB free of <?= e(number_format((float) $d['total_gb'], 0)) ?> GB</small></span><?= pct_bar((float) $d['used_percent'], 'disk') ?></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
</section>

<?php if ($top_cpu): ?>
<section class="panel">
  <div class="panel-h"><h2>Server utilisation (latest agent reports)</h2></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Device</th><th>CPU</th><th>Memory</th></tr></thead>
    <tbody><?php foreach ($top_cpu as $m): ?>
      <tr><td><a class="name" href="<?= e(url('/devices/' . $m['device_id'])) ?>"><?= e($m['name']) ?></a></td>
        <td><?= pct_bar($m['cpu_percent'] !== null ? (float) $m['cpu_percent'] : null, 'cpu') ?></td>
        <td><?= pct_bar($m['mem_percent'] !== null ? (float) $m['mem_percent'] : null, 'mem') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>
