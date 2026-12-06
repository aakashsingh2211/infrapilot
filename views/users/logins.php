<section class="toolbar">
  <div class="chips"><a class="chip" href="<?= e(url('/users')) ?>">Users</a><a class="chip on" href="<?= e(url('/logins')) ?>">Login history</a><a class="chip" href="<?= e(url('/audit')) ?>">Audit log</a></div>
</section>
<section class="panel">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Time</th><th>Account</th><th>Result</th><th>IP address</th><th class="hide-sm">Browser</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td class="sub"><?= e(fmt_time($r['created_at'], 'Y-m-d H:i:s')) ?></td><td><?= e($r['name'] ?? $r['email']) ?><div class="sub"><?= e($r['email']) ?></div></td>
        <td><?= (int) $r['success'] === 1 ? '<span class="badge st-up"><i class="dot"></i>Success</span>' : '<span class="badge st-down"><i class="dot"></i>' . e(str_replace('_', ' ', (string) $r['reason'])) . '</span>' ?></td>
        <td class="mono"><?= e($r['ip_address']) ?></td><td class="sub hide-sm"><?= e(mb_strimwidth((string) $r['user_agent'], 0, 80, '…')) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
