<?php
use InfraPilot\Core\Auth;

$canEdit = Auth::can('operator');
$qs = static fn (array $over) => '?' . http_build_query(array_filter(array_merge($filters, $over), static fn ($v) => $v !== '' && $v !== null));
?>
<section class="grid g-3">
  <div class="panel kpi <?= ($counts['critical'] ?? 0) > 0 ? 'k-down' : 'k-up' ?>"><div class="k-label"><?= icon('alert') ?> Active critical</div><div class="k-value"><?= (int) ($counts['critical'] ?? 0) ?></div></div>
  <div class="panel kpi k-warn"><div class="k-label"><?= icon('pulse') ?> Open (unacknowledged)</div><div class="k-value"><?= (int) ($counts['open'] ?? 0) ?></div></div>
  <div class="panel kpi k-info"><div class="k-label"><?= icon('user') ?> Acknowledged</div><div class="k-value"><?= (int) ($counts['acknowledged'] ?? 0) ?></div></div>
</section>

<section class="panel">
  <div class="panel-h">
    <div class="chips">
      <?php foreach (['active' => 'Active', 'open' => 'Open', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved', 'all' => 'All'] as $s => $l): ?>
        <a class="chip <?= $filters['status'] === $s ? 'on' : '' ?>" href="<?= e(url('/alerts') . $qs(['status' => $s, 'page' => null])) ?>"><?= e($l) ?></a>
      <?php endforeach; ?>
    </div>
    <form class="actions" method="get" action="<?= e(url('/alerts')) ?>">
      <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
      <select name="severity" data-autosubmit aria-label="Severity"><option value="">Any severity</option><?php foreach (['critical', 'warning', 'info'] as $s): ?><option <?= $filters['severity'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
      <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search alerts or devices">
    </form>
  </div>
  <?php if (!$alerts): ?>
    <div class="empty"><?= icon('check') ?><h3>Nothing here</h3><p><?= $filters['status'] === 'active' ? 'No active alerts. Everything that is monitored is healthy.' : 'No alerts match these filters.' ?></p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Severity</th><th>Alert</th><th class="hide-sm">Device</th><th>Status</th><th class="hide-sm">Opened</th><th class="hide-sm">Duration</th><?php if ($canEdit): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($alerts as $a): $end = $a['resolved_at'] ?? now_utc(); ?>
      <tr>
        <td><?= severity_badge($a['severity']) ?></td>
        <td><span class="name"><?= e($a['title']) ?></span><div class="sub"><?= nl2br(e(mb_strimwidth((string) $a['message'], 0, 220, '…'))) ?></div></td>
        <td class="hide-sm"><?php if ($a['device_id']): ?><a href="<?= e(url('/devices/' . $a['device_id'])) ?>"><?= e($a['device_name']) ?></a><?php else: ?>—<?php endif; ?></td>
        <td><span class="badge st-<?= e(['open' => 'down', 'acknowledged' => 'warning', 'resolved' => 'up'][$a['status']]) ?>"><i class="dot"></i><?= e(ucfirst($a['status'])) ?></span>
          <?php if ($a['ack_name']): ?><div class="sub">by <?= e($a['ack_name']) ?></div><?php endif; ?></td>
        <td class="sub hide-sm"><?= e(fmt_time($a['created_at'])) ?></td>
        <td class="sub hide-sm"><?= e(format_duration(max(0, strtotime($end) - strtotime($a['created_at'])))) ?></td>
        <?php if ($canEdit): ?>
        <td><div class="row-actions">
          <?php if ($a['status'] === 'open'): ?>
            <form method="post" action="<?= e(url('/alerts/' . $a['id'] . '/ack')) ?>" class="inline"><?= csrf_field() ?><button class="btn sm warn">Acknowledge</button></form>
          <?php endif; ?>
          <?php if ($a['status'] !== 'resolved'): ?>
            <form method="post" action="<?= e(url('/alerts/' . $a['id'] . '/resolve')) ?>" class="inline" data-confirm="Mark this alert as resolved? If the condition is still present, monitoring will raise it again."><?= csrf_field() ?><button class="btn sm ghost">Resolve</button></form>
          <?php endif; ?>
        </div></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($pages > 1): ?>
    <div class="pager">
      <?php if ($page > 1): ?><a class="btn sm ghost" href="<?= e(url('/alerts') . $qs(['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
      <span class="muted small">Page <?= $page ?> of <?= $pages ?> (<?= $total ?>)</span>
      <?php if ($page < $pages): ?><a class="btn sm ghost" href="<?= e(url('/alerts') . $qs(['page' => $page + 1])) ?>">Older →</a><?php endif; ?>
    </div>
  <?php endif; ?>
  <?php endif; ?>
</section>
