<?php $errs = $errors ?? []; ?>
<div class="panel auth-card wide">
  <h2>Install InfraPilot</h2>
  <p class="lead">This one-time wizard checks your server, creates the database tables and your administrator account, then locks itself.</p>

  <h3>1. Server requirements</h3>
  <ul class="req-list">
    <?php foreach ($requirements as $r): ?>
      <li>
        <?php if ($r['ok']): ?><span class="req-ok"><?= icon('check') ?></span>
        <?php elseif ($r['required']): ?><span class="req-bad"><?= icon('x') ?></span>
        <?php else: ?><span class="req-opt"><?= icon('alert') ?></span><?php endif; ?>
        <?= e($r['label']) ?><small><?= e($r['detail']) ?></small>
      </li>
    <?php endforeach; ?>
  </ul>
  <?= field_error($errs, 'requirements') ?>
  <?= field_error($errs, 'install') ?>

  <form method="post" action="<?= e(url('/install')) ?>">
    <?= csrf_field() ?>
    <h3 class="mt">2. Database</h3>
    <?php if ($envConfigured): ?>
      <p class="hint">Database settings are provided by environment variables / .env (e.g. Docker). They will be used as-is.</p>
    <?php else: ?>
      <div class="form-grid">
        <div class="field"><label>Host</label><input type="text" name="db_host" value="<?= e(old($old, 'db_host', $defaults['db_host'])) ?>" required></div>
        <div class="field"><label>Port</label><input type="number" name="db_port" value="<?= e(old($old, 'db_port', $defaults['db_port'])) ?>" required></div>
        <div class="field"><label>Database name</label><input type="text" name="db_name" value="<?= e(old($old, 'db_name', $defaults['db_name'])) ?>" required></div>
        <div class="field"><label>User</label><input type="text" name="db_user" value="<?= e(old($old, 'db_user', $defaults['db_user'])) ?>" required></div>
        <div class="field full"><label>Password</label><input type="password" name="db_pass" autocomplete="off"><p class="hint">Create the database and user first — see docs/installation.md.</p></div>
      </div>
    <?php endif; ?>
    <?= field_error($errs, 'db_host') ?>

    <h3 class="mt">3. Organisation</h3>
    <div class="form-grid">
      <div class="field"><label>Organisation name</label><input type="text" name="org_name" value="<?= e(old($old, 'org_name')) ?>" required placeholder="Example Corp"><?= field_error($errs, 'org_name') ?></div>
      <div class="field"><label>Timezone</label>
        <select name="timezone"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option <?= $tz === old($old, 'timezone', 'UTC') ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select>
        <?= field_error($errs, 'timezone') ?></div>
      <div class="field full"><label>Application URL</label><input type="url" name="app_url" value="<?= e(old($old, 'app_url', $defaults['app_url'])) ?>" required><p class="hint">Used in emailed links and agent install commands.</p><?= field_error($errs, 'app_url') ?></div>
    </div>

    <h3 class="mt">4. Administrator account</h3>
    <div class="form-grid">
      <div class="field"><label>Name</label><input type="text" name="admin_name" value="<?= e(old($old, 'admin_name')) ?>" required><?= field_error($errs, 'admin_name') ?></div>
      <div class="field"><label>Email</label><input type="email" name="admin_email" value="<?= e(old($old, 'admin_email')) ?>" required><?= field_error($errs, 'admin_email') ?></div>
      <div class="field"><label>Password</label><input type="password" name="admin_password" required minlength="10" autocomplete="new-password"><?= field_error($errs, 'admin_password') ?></div>
      <div class="field"><label>Confirm password</label><input type="password" name="admin_password_confirm" required autocomplete="new-password"></div>
    </div>
    <button class="btn" type="submit" <?= $met ? '' : 'disabled' ?>>Install InfraPilot</button>
  </form>
</div>
