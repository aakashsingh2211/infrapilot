<?php
use InfraPilot\Controllers\DeviceController;

$d = $device ?? [];
$val = static fn (string $k, string $def = '') => old($old, $k, $d[$k] ?? $def);
$isEdit = $device !== null;
?>
<section class="panel">
  <div class="panel-h"><h2><?= $isEdit ? 'Device details' : 'New device' ?></h2></div>
  <div class="panel-b">
    <form method="post" action="<?= e(url($isEdit ? '/devices/' . $d['id'] : '/devices')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field"><label for="name">Name *</label><input id="name" type="text" name="name" value="<?= e($val('name')) ?>" required maxlength="120" placeholder="e.g. FS-01 File Server"><?= field_error($errors, 'name') ?></div>
        <div class="field"><label for="device_type">Type</label>
          <select id="device_type" name="device_type"><?php foreach (DeviceController::TYPES as $k => $v): ?><option value="<?= e($k) ?>" <?= $val('device_type', 'server') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
        </div>
        <div class="field"><label for="hostname">Hostname</label><input id="hostname" type="text" name="hostname" value="<?= e($val('hostname')) ?>" placeholder="fs01.corp.example"><?= field_error($errors, 'hostname') ?></div>
        <div class="field"><label for="ip_address">IP address</label><input id="ip_address" type="text" name="ip_address" value="<?= e($val('ip_address')) ?>" placeholder="192.0.2.15"><?= field_error($errors, 'ip_address') ?></div>
        <div class="field"><label for="location">Location</label><input id="location" type="text" name="location" value="<?= e($val('location')) ?>" placeholder="HQ — Server room"></div>
        <div class="field"><label for="department">Department</label><input id="department" type="text" name="department" value="<?= e($val('department')) ?>" placeholder="IT"></div>
        <div class="field"><label for="os">Operating system</label><input id="os" type="text" name="os" value="<?= e($val('os')) ?>" placeholder="Windows Server 2022"></div>
        <div class="field"><label for="device_group">Group</label><input id="device_group" type="text" name="device_group" value="<?= e($val('device_group')) ?>" placeholder="Core infrastructure"></div>
        <div class="field full"><label for="tags">Tags</label><input id="tags" type="text" name="tags" value="<?= e($val('tags')) ?>" placeholder="production, backup, rack-a"><p class="hint">Comma-separated.</p></div>
        <div class="field full"><label for="notes">Notes</label><textarea id="notes" name="notes" maxlength="2000"><?= e($val('notes')) ?></textarea></div>
        <?php if ($isEdit): ?>
          <div class="field full"><label class="check-row"><input type="checkbox" name="monitoring_enabled" value="1" <?= (int) ($d['monitoring_enabled'] ?? 1) === 1 ? 'checked' : '' ?>> Monitoring enabled (uncheck to pause checks and alerts during maintenance)</label></div>
        <?php else: ?>
          <div class="field full"><label class="check-row"><input type="checkbox" name="add_ping" value="1" checked> Add a ping check automatically (uses IP address or hostname)</label></div>
        <?php endif; ?>
      </div>
      <div class="form-actions">
        <a class="btn ghost" href="<?= e(url($isEdit ? '/devices/' . $d['id'] : '/devices')) ?>">Cancel</a>
        <button class="btn" type="submit"><?= $isEdit ? 'Save changes' : 'Add device' ?></button>
      </div>
    </form>
  </div>
</section>
