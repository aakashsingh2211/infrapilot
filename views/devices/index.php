<?php
use InfraPilot\Controllers\DeviceController;
use InfraPilot\Core\Auth;

$canEdit = Auth::can('operator');
$qs = static fn (array $over) => '?' . http_build_query(array_filter(array_merge($filters, $over), static fn ($v) => $v !== '' && $v !== null));
?>
<section class="toolbar">
  <div class="chips">
    <?php foreach (['' => 'All', 'down' => 'Offline', 'warning' => 'Warning', 'up' => 'Online', 'unknown' => 'Unknown', 'paused' => 'Paused'] as $s => $label): ?>
      <a class="chip <?= $filters['status'] === $s ? 'on' : '' ?>" href="<?= e(url('/devices') . $qs(['status' => $s])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <span class="grow"></span>
  <a class="btn ghost" href="<?= e(url('/devices/export')) ?>"><?= icon('download') ?> Export CSV</a>
  <?php if ($canEdit): ?>
    <button class="btn ghost" data-open="#import-panel" type="button"><?= icon('upload') ?> Import CSV</button>
    <a class="btn" href="<?= e(url('/devices/create')) ?>"><?= icon('plus') ?> Add device</a>
  <?php endif; ?>
</section>

<?php if ($canEdit): ?>
<section class="panel" id="import-panel" hidden>
  <div class="panel-h"><h2>Bulk import devices from CSV</h2></div>
  <div class="panel-b">
    <form method="post" action="<?= e(url('/devices/import')) ?>" enctype="multipart/form-data" class="toolbar">
      <?= csrf_field() ?>
      <input type="file" name="csv" accept=".csv,text/csv" required>
      <button class="btn"><?= icon('upload') ?> Import</button>
    </form>
    <p class="hint">Columns: <code>name</code> (required), <code>hostname</code>, <code>ip_address</code>, <code>device_type</code>, <code>location</code>, <code>department</code>, <code>os</code>, <code>device_group</code>, <code>tags</code>, <code>checks</code>.
      The <code>checks</code> column accepts a <code>;</code>-separated list such as <code>ping;tcp:3389;http:https://intranet.example.com</code>.
      Download an <a href="<?= e(url('/devices/export')) ?>">export</a> to get a ready-made template. Max 1,000 rows / 1 MB.</p>
  </div>
</section>
<?php endif; ?>

<section class="panel">
  <div class="panel-h">
    <form class="toolbar grow" method="get" action="<?= e(url('/devices')) ?>">
      <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
      <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name, IP, hostname, tag, location">
      <select name="device_type" data-autosubmit aria-label="Device type">
        <option value="">All types</option>
        <?php foreach (DeviceController::TYPES as $k => $v): ?><option value="<?= e($k) ?>" <?= $filters['device_type'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
      <?php if ($groups): ?>
        <select name="group" data-autosubmit aria-label="Group">
          <option value="">All groups</option>
          <?php foreach ($groups as $g): ?><option <?= $filters['group'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
        </select>
      <?php endif; ?>
      <button class="btn ghost"><?= icon('search') ?> Filter</button>
    </form>
    <div class="actions muted small"><?= count($devices) ?> device<?= count($devices) === 1 ? '' : 's' ?></div>
  </div>
  <?php if (!$devices): ?>
    <div class="empty">
      <?= icon('devices') ?>
      <h3><?= $filters['q'] || $filters['status'] || $filters['device_type'] ? 'No devices match these filters' : 'No devices yet' ?></h3>
      <p>Devices are anything you want to watch: servers, switches, firewalls, NAS boxes, printers or websites.</p>
      <?php if ($canEdit): ?><a class="btn" href="<?= e(url('/devices/create')) ?>"><?= icon('plus') ?> Add device</a><?php endif; ?>
    </div>
  <?php else: ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Status</th><th>Device</th><th class="hide-sm">Type</th><th>Address</th><th class="hide-sm">Location</th><th class="hide-sm">Tags</th><th class="num hide-sm">Checks</th><th class="num">Resp.</th><th class="hide-sm">Last seen</th></tr></thead>
    <tbody>
    <?php foreach ($devices as $d): ?>
      <tr>
        <td><?= status_badge($d['status']) ?></td>
        <td><a class="name" href="<?= e(url('/devices/' . $d['id'])) ?>"><?= e($d['name']) ?></a><div class="sub"><?= e($d['hostname'] ?? '') ?><?= $d['has_agent'] ? ' · agent' : '' ?></div></td>
        <td class="hide-sm"><?= e(type_label($d['device_type'])) ?></td>
        <td class="mono"><?= e($d['ip_address'] ?? '—') ?></td>
        <td class="hide-sm"><?= e($d['location'] ?? '—') ?><div class="sub"><?= e($d['department'] ?? '') ?></div></td>
        <td class="hide-sm"><?php foreach (array_filter(array_map('trim', explode(',', (string) $d['tags']))) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?><?php if ($d['device_group']): ?><span class="tag">▣ <?= e($d['device_group']) ?></span><?php endif; ?></td>
        <td class="num hide-sm"><?= (int) $d['check_count'] ?></td>
        <td class="num mono"><?= $d['avg_ms'] !== null ? e($d['avg_ms']) . ' ms' : '—' ?></td>
        <td class="hide-sm sub"><?= e(time_ago($d['last_seen_at'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
