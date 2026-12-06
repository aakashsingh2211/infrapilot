<?php use InfraPilot\Controllers\UserController; $u = $editUser ?? []; $isEdit = $editUser !== null; ?>
<section class="panel">
  <div class="panel-h"><h2><?= $isEdit ? 'Edit user' : 'New user' ?></h2></div>
  <div class="panel-b">
    <form method="post" action="<?= e(url($isEdit ? '/users/' . $u['id'] : '/users')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field"><label>Name</label><input type="text" name="name" value="<?= e(old($old, 'name', $u['name'] ?? '')) ?>" required><?= field_error($errors, 'name') ?></div>
        <div class="field"><label>Email</label><input type="email" name="email" value="<?= e(old($old, 'email', $u['email'] ?? '')) ?>" required><?= field_error($errors, 'email') ?></div>
        <div class="field"><label>Role</label><select name="role"><?php foreach (UserController::ROLE_LABELS as $k => $v): ?><option value="<?= e($k) ?>" <?= old($old, 'role', $u['role'] ?? 'viewer') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><?= field_error($errors, 'role') ?></div>
        <div class="field"><label><?= $isEdit ? 'New password (leave blank to keep)' : 'Password' ?></label><input type="password" name="password" autocomplete="new-password" <?= $isEdit ? '' : 'required' ?>><p class="hint">Minimum 10 characters with a letter and a number.</p><?= field_error($errors, 'password') ?></div>
        <?php if ($isEdit): ?>
          <div class="field"><label class="check-row"><input type="checkbox" name="active" value="1" <?= (int) ($u['active'] ?? 1) === 1 ? 'checked' : '' ?>> Account active</label></div>
          <div class="field"><label class="check-row"><input type="checkbox" name="unlock" value="1"> Clear failed-login lockout</label></div>
        <?php endif; ?>
      </div>
      <div class="form-actions"><a class="btn ghost" href="<?= e(url('/users')) ?>">Cancel</a><button class="btn"><?= $isEdit ? 'Save' : 'Create user' ?></button></div>
    </form>
  </div>
</section>
