<?php use InfraPilot\Controllers\UserController; ?>
<section class="grid g-2">
  <div class="panel">
    <div class="panel-h"><h2>Profile</h2></div>
    <div class="panel-b"><dl class="kv"><dt>Name</dt><dd><?= e($user['name']) ?></dd><dt>Email</dt><dd><?= e($user['email']) ?></dd><dt>Role</dt><dd><?= e(UserController::ROLE_LABELS[$user['role']]) ?></dd></dl></div>
  </div>
  <div class="panel">
    <div class="panel-h"><h2>Change password</h2></div>
    <div class="panel-b">
      <form method="post" action="<?= e(url('/account/password')) ?>">
        <?= csrf_field() ?>
        <div class="field"><label>Current password</label><input type="password" name="current_password" required autocomplete="current-password"></div>
        <div class="form-grid">
          <div class="field"><label>New password</label><input type="password" name="password" required minlength="10" autocomplete="new-password"></div>
          <div class="field"><label>Confirm</label><input type="password" name="password_confirm" required autocomplete="new-password"></div>
        </div>
        <div class="form-actions"><button class="btn">Update password</button></div>
      </form>
    </div>
  </div>
</section>
<section class="panel">
  <div class="panel-h"><h2>Personal API tokens</h2><div class="actions muted small">Tokens act with your role (<?= e(UserController::ROLE_LABELS[$user['role']]) ?>)</div></div>
  <div class="panel-b">
    <?php if ($newToken): ?>
      <p><strong>Your new token — copy it now, it won't be shown again:</strong></p>
      <div class="secret-box"><code id="api-token"><?= e($newToken) ?></code><button class="btn sm ghost" data-copy="#api-token" type="button">Copy</button></div>
      <pre class="code">curl -H "Authorization: Bearer <?= e($newToken) ?>" <?= e(rtrim((string) InfraPilot\Core\Config::get('APP_URL'), '/')) ?>/api/v1/status</pre>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/account/tokens')) ?>" class="toolbar mt-s"><?= csrf_field() ?><input type="text" name="name" placeholder="Token name, e.g. Grafana" maxlength="80" class="w-auto"><button class="btn"><?= icon('key') ?> Create token</button></form>
  </div>
  <?php if ($tokens): ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Name</th><th>Prefix</th><th>Created</th><th>Last used</th><th></th></tr></thead>
    <tbody><?php foreach ($tokens as $t): ?>
      <tr><td class="name"><?= e($t['name']) ?></td><td class="mono"><?= e($t['token_prefix']) ?>…</td><td class="sub"><?= e(fmt_time($t['created_at'])) ?></td><td class="sub"><?= e(time_ago($t['last_used_at'])) ?></td>
        <td><div class="row-actions"><form method="post" action="<?= e(url('/account/tokens/' . $t['id'] . '/revoke')) ?>" data-confirm="Revoke token “<?= e($t['name']) ?>”? Integrations using it will stop working."><?= csrf_field() ?><button class="btn sm ghost">Revoke</button></form></div></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<section class="panel">
  <div class="panel-h"><h2>Your recent sign-ins</h2></div>
  <ul class="list"><?php foreach ($logins as $l): ?>
    <li><?= (int) $l['success'] === 1 ? status_badge('up') : status_badge('down') ?><span class="l-main"><strong class="mono"><?= e($l['ip_address']) ?></strong><small><?= e(fmt_time($l['created_at'], 'Y-m-d H:i:s')) ?> · <?= e(mb_strimwidth((string) $l['user_agent'], 0, 70, '…')) ?></small></span></li>
  <?php endforeach; ?></ul>
</section>
