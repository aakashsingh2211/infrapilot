<?php
$base = url('/reports/view') . '?type=' . urlencode($type) . '&from=' . urlencode($fromLocal) . '&to=' . urlencode($toLocal);
?>
<?php if (!$print): ?>
<section class="panel">
  <div class="panel-b">
    <form class="toolbar" method="get" action="<?= e(url('/reports/view')) ?>">
      <input type="hidden" name="type" value="<?= e($type) ?>">
      <?php if ($type !== 'disks'): ?>
        <label class="inline-label">From <input type="date" name="from" value="<?= e($fromLocal) ?>"></label>
        <label class="inline-label">To <input type="date" name="to" value="<?= e($toLocal) ?>"></label>
        <button class="btn ghost">Apply</button>
      <?php endif; ?>
      <span class="grow"></span>
      <a class="btn ghost" href="<?= e($base . '&format=csv') ?>"><?= icon('download') ?> Export CSV</a>
      <a class="btn ghost" href="<?= e($base . '&format=print') ?>" target="_blank" rel="noopener"><?= icon('printer') ?> Printable</a>
    </form>
  </div>
</section>
<?php else: ?>
  <h1 class="print-title"><?= e($title) ?></h1>
  <p class="muted"><?= $type === 'disks' ? 'Current snapshot' : e($fromLocal . ' → ' . $toLocal) ?></p>
<?php endif; ?>

<?php if ($type === 'daily'): $s = $report; ?>
  <section class="grid g-4">
    <div class="panel kpi k-info"><div class="k-label">Devices</div><div class="k-value"><?= (int) ($s['devices']['total'] ?? 0) ?></div><div class="k-sub"><b><?= (int) ($s['devices']['up'] ?? 0) ?></b> online · <b><?= (int) ($s['devices']['down'] ?? 0) ?></b> offline</div></div>
    <div class="panel kpi k-up"><div class="k-label">Availability</div><div class="k-value"><?= e(fmt_pct($s['availability'])) ?></div></div>
    <div class="panel kpi k-warn"><div class="k-label">Alerts opened</div><div class="k-value"><?= (int) ($s['alerts']['opened'] ?? 0) ?></div><div class="k-sub"><b><?= (int) ($s['alerts']['critical'] ?? 0) ?></b> critical</div></div>
    <div class="panel kpi k-down"><div class="k-label">Open right now</div><div class="k-value"><?= (int) $s['open_alerts'] ?></div></div>
  </section>
  <section class="grid g-2">
    <div class="panel"><div class="panel-h"><h2>Lowest availability</h2></div>
      <?php if ($s['worst']): ?><table class="t"><tbody><?php foreach ($s['worst'] as $w): ?><tr><td class="name"><?= e($w['name']) ?></td><td class="num"><?= e(fmt_pct((float) $w['availability'], 3)) ?></td></tr><?php endforeach; ?></tbody></table>
      <?php else: ?><div class="empty"><p>Every device was 100% available (or has no checks).</p></div><?php endif; ?>
    </div>
    <div class="panel"><div class="panel-h"><h2>Disks above 80%</h2></div>
      <?php if ($s['disks']): ?><table class="t"><tbody><?php foreach ($s['disks'] as $d): ?><tr><td class="name"><?= e($d['device_name']) ?> <span class="mono muted"><?= e($d['mount']) ?></span></td><td><?= pct_bar((float) $d['used_percent'], 'disk') ?></td></tr><?php endforeach; ?></tbody></table>
      <?php else: ?><div class="empty"><p>No volumes above 80%.</p></div><?php endif; ?>
    </div>
  </section>
  <section class="panel"><div class="panel-h"><h2>Critical incidents</h2></div>
    <?php if ($s['incidents']): ?><table class="t"><thead><tr><th>Opened</th><th>Incident</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($s['incidents'] as $i): ?><tr><td class="sub"><?= e(fmt_time($i['created_at'])) ?></td><td class="name"><?= e($i['title']) ?></td><td><?= e($i['status']) ?></td></tr><?php endforeach; ?>
    </tbody></table><?php else: ?><div class="empty"><p>No critical incidents in this period.</p></div><?php endif; ?>
  </section>

<?php elseif ($type === 'availability' || $type === 'uptime'): ?>
  <section class="panel"><div class="panel-h"><h2>Devices</h2></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Device</th><th class="hide-sm">Type</th><th class="hide-sm">Location</th><th>Status</th><th class="num">Samples</th><th>Availability</th><th class="num">Avg response</th></tr></thead>
      <tbody><?php foreach ($report['devices'] as $r): ?>
        <tr><td class="name"><?= e($r['name']) ?><div class="sub mono"><?= e($r['ip_address'] ?? '') ?></div></td><td class="hide-sm"><?= e(type_label($r['device_type'])) ?></td><td class="hide-sm"><?= e($r['location'] ?? '—') ?></td>
          <td><?= status_badge($r['status']) ?></td><td class="num"><?= (int) $r['samples'] ?></td>
          <td><?= $r['availability'] === null ? '<span class="muted">no data</span>' : '<span class="pbar pbar-' . ((float) $r['availability'] >= 99.9 ? 'ok' : ((float) $r['availability'] >= 99 ? 'warn' : 'crit')) . '"><span data-pct="' . e($r['availability']) . '"></span></span><span class="pval">' . e(number_format((float) $r['availability'], 3)) . '%</span>' ?></td>
          <td class="num mono"><?= $r['avg_ms'] !== null ? e($r['avg_ms']) . ' ms' : '—' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </section>
  <?php if (isset($report['checks'])): ?>
  <section class="panel"><div class="panel-h"><h2>Checks</h2></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Device</th><th>Check</th><th class="num">Samples</th><th class="num">Availability</th><th class="num">Avg</th><th class="num">Max</th></tr></thead>
      <tbody><?php foreach ($report['checks'] as $r): ?>
        <tr><td><?= e($r['device_name']) ?></td><td class="mono"><?= e(InfraPilot\Monitoring\CheckRunner::label($r)) ?></td><td class="num"><?= (int) $r['samples'] ?></td>
          <td class="num"><?= e(fmt_pct($r['availability'] !== null ? (float) $r['availability'] : null, 3)) ?></td><td class="num"><?= $r['avg_ms'] !== null ? e($r['avg_ms']) . ' ms' : '—' ?></td><td class="num"><?= $r['max_ms'] !== null ? e($r['max_ms']) . ' ms' : '—' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </section>
  <?php endif; ?>

<?php elseif ($type === 'incidents'): ?>
  <section class="panel">
    <?php if ($report['incidents']): ?>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Opened</th><th>Device</th><th>Incident</th><th>Status</th><th class="hide-sm">Acknowledged by</th><th class="num">Duration</th></tr></thead>
      <tbody><?php foreach ($report['incidents'] as $i): ?>
        <tr><td class="sub"><?= e(fmt_time($i['created_at'])) ?></td><td><?= e($i['device_name'] ?? '—') ?></td><td class="name"><?= e($i['title']) ?></td><td><?= e($i['status']) ?></td><td class="hide-sm"><?= e($i['ack_name'] ?? '—') ?></td><td class="num"><?= e(format_duration((int) $i['duration_s'])) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php else: ?><div class="empty"><?= icon('check') ?><h3>No critical incidents</h3><p>No critical alerts were raised in this period.</p></div><?php endif; ?>
  </section>

<?php elseif ($type === 'disks'): ?>
  <section class="panel">
    <?php if ($report['disks']): ?>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Device</th><th>Volume</th><th>Used</th><th class="num">Free</th><th class="num">Size</th><th class="hide-sm">Source</th><th class="hide-sm">Updated</th></tr></thead>
      <tbody><?php foreach ($report['disks'] as $k): ?>
        <tr><td class="name"><?= e($k['device_name']) ?></td><td class="mono"><?= e($k['mount']) ?></td><td><?= pct_bar((float) $k['used_percent'], 'disk') ?></td>
          <td class="num"><?= e(number_format((float) $k['total_gb'] - (float) $k['used_gb'], 1)) ?> GB</td><td class="num"><?= e(number_format((float) $k['total_gb'], 1)) ?> GB</td>
          <td class="hide-sm"><?= e($k['source']) ?></td><td class="sub hide-sm"><?= e(fmt_time($k['updated_at'])) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php else: ?><div class="empty"><?= icon('disk') ?><h3>No storage data yet</h3><p>Install an agent or add an SNMP storage check.</p></div><?php endif; ?>
  </section>
<?php endif; ?>
