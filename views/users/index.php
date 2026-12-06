<?php use InfraPilot\Controllers\UserController; use InfraPilot\Core\Auth; ?>
<section class="toolbar">
  <div class="chips"><a class="chip on" href="<?= e(url('/users')) ?>">Users</a><a class="chip" href="<?= e(url('/logins')) ?>">Login history</a><a class="chip" href="<?= e(url('/audit')) ?>">Audit log</a></div>
  <span class="grow"></span>
  <a class="btn" href="<?= e(url('/users/create')) ?>"><?= icon('plus') ?> Add user</a>
</section>
<section class="grid g-3">
  <div class="panel panel-b"><div class="k-label"><?= icon('shield') ?> Administrator</div><p class="muted small">Full access: users, settings, audit log, plus everything operators can do.</p></div>
  <div class="panel panel-b"><div class="k-label"><?= icon('settings') ?> IT Operator</div><p class="muted small">Manage devices, checks and agents; acknowledge and resolve alerts; run reports.</p></div>
  <div class="panel panel-b"><div class="k-label"><?= icon('user') ?> Read-only</div><p class="muted small">View dashboards, devices, alerts and reports. Cannot change anything.</p></div>
</section>
<section class="panel">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>User</th><th>Role</th><th>Status</th><th class="hide-sm">Last login</th><th></th></tr></thead>
    <tbody><?php foreach ($users as $u): ?>
      <tr>
        <td><span class="name"><?= e($u['name']) ?></span><div class="sub"><?= e($u['email']) ?></div></td>
        <td><?= e(UserController::ROLE_LABELS[$u['role']]) ?></td>
        <td><?php if ((int) $u['active'] !== 1): ?><?= status_badge('paused') ?><?php elseif ($u['locked_until'] && strtotime($u['locked_until'] . ' UTC') > time()): ?><span class="badge st-warning"><i class="dot"></i>Locked</span><?php else: ?><span class="badge st-up"><i class="dot"></i>Active</span><?php endif; ?></td>
        <td class="sub hide-sm"><?= e(fmt_time($u['last_login_at'])) ?></td>
        <td><div class="row-actions">
          <a class="btn sm ghost" href="<?= e(url('/users/' . $u['id'] . '/edit')) ?>">Edit</a>
          <?php if ((int) $u['id'] !== Auth::id()): ?>
          <form method="post" action="<?= e(url('/users/' . $u['id'] . '/delete')) ?>" class="inline" data-confirm="Delete user <?= e($u['email']) ?>? Their API tokens are revoked too."><?= csrf_field() ?><button class="btn sm ghost" aria-label="Delete user"><?= icon('x') ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
