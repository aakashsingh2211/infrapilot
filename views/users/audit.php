<section class="toolbar">
  <div class="chips"><a class="chip" href="<?= e(url('/users')) ?>">Users</a><a class="chip" href="<?= e(url('/logins')) ?>">Login history</a><a class="chip on" href="<?= e(url('/audit')) ?>">Audit log</a></div>
  <span class="grow"></span>
  <form method="get" action="<?= e(url('/audit')) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Filter by action, user, detail"></form>
</section>
<section class="panel">
  <?php if (!$logs): ?><div class="empty"><?= icon('audit') ?><h3>No audit entries</h3></div><?php else: ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Time</th><th>User</th><th>Action</th><th class="hide-sm">Target</th><th class="hide-sm">Details</th><th class="hide-sm">IP</th></tr></thead>
    <tbody><?php foreach ($logs as $l): ?>
      <tr><td class="sub"><?= e(fmt_time($l['created_at'], 'Y-m-d H:i:s')) ?></td><td><?= e($l['user_name'] ?? '—') ?></td><td class="mono"><?= e($l['action']) ?></td>
        <td class="hide-sm"><?= e($l['entity'] ? $l['entity'] . ($l['entity_id'] ? ' #' . $l['entity_id'] : '') : '—') ?></td>
        <td class="mono small hide-sm"><?= e(mb_strimwidth((string) $l['details'], 0, 140, '…')) ?></td><td class="mono small hide-sm"><?= e($l['ip_address'] ?? '') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
