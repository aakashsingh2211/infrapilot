<?php
use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;

$openAlerts = (int) Database::value("SELECT COUNT(*) FROM alerts WHERE status = 'open'");
$nav = [
    ['/', 'dashboard', 'Dashboard', 'viewer'],
    ['/devices', 'devices', 'Devices', 'viewer'],
    ['/alerts', 'alert', 'Alerts', 'viewer'],
    ['/reports', 'report', 'Reports', 'viewer'],
];
$admin = [
    ['/users', 'users', 'Users & access', 'admin'],
    ['/audit', 'audit', 'Audit log', 'admin'],
    ['/settings', 'settings', 'Settings', 'admin'],
];
$isActive = static function (string $href) use ($path): bool {
    return $href === '/' ? $path === '/' : str_starts_with($path, $href);
};
?><!doctype html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark light">
<title><?= e($title ?? 'InfraPilot') ?> · <?= e(Settings::get('org_name')) ?> · InfraPilot</title>
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<script src="<?= e(asset('theme.js')) ?>"></script>
</head>
<body>
<?= InfraPilot\Core\View::partial('partials/icons') ?>
<div class="shell">
  <aside class="side" id="sidebar">
    <a class="brand" href="<?= e(url('/')) ?>">
      <?= icon('logo', 'brand-mark') ?>
      <span><strong>InfraPilot</strong><small><?= e(Settings::get('org_name')) ?></small></span>
    </a>
    <nav class="nav">
      <p class="nav-label">Monitor</p>
      <?php foreach ($nav as [$href, $ic, $label]): ?>
        <a href="<?= e(url($href)) ?>" class="<?= $isActive($href) ? 'active' : '' ?>">
          <?= icon($ic) ?><span><?= e($label) ?></span>
          <?php if ($href === '/alerts' && $openAlerts > 0): ?><em class="count"><?= $openAlerts ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <?php if (Auth::can('admin')): ?>
        <p class="nav-label">Administration</p>
        <?php foreach ($admin as [$href, $ic, $label]): ?>
          <a href="<?= e(url($href)) ?>" class="<?= $isActive($href) ? 'active' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span></a>
        <?php endforeach; ?>
      <?php endif; ?>
    </nav>
    <div class="side-foot">
      <a href="<?= e(url('/account')) ?>" class="me">
        <span class="avatar"><?= e(strtoupper(mb_substr($user['name'] ?? '?', 0, 1))) ?></span>
        <span><strong><?= e($user['name'] ?? '') ?></strong><small><?= e(InfraPilot\Controllers\UserController::ROLE_LABELS[$user['role'] ?? 'viewer'] ?? '') ?></small></span>
      </a>
      <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button class="icon-btn" title="Sign out" aria-label="Sign out"><?= icon('logout') ?></button></form>
    </div>
  </aside>
  <div class="main">
    <header class="top">
      <button class="icon-btn menu-btn" data-toggle-sidebar aria-label="Open menu"><?= icon('menu') ?></button>
      <h1><?= e($title ?? '') ?></h1>
      <div class="top-actions">
        <form class="top-search" method="get" action="<?= e(url('/devices')) ?>" role="search">
          <?= icon('search') ?><input type="search" name="q" placeholder="Find a device, IP or tag…" aria-label="Search devices">
        </form>
        <button class="icon-btn" data-theme-toggle title="Toggle light/dark theme" aria-label="Toggle theme"><?= icon('moon', 'ic only-dark') ?><?= icon('sun', 'ic only-light') ?></button>
      </div>
    </header>
    <main class="content">
      <?php foreach ($flash as [$type, $msg]): ?>
        <div class="flash flash-<?= e($type) ?>" role="status"><?= e($msg) ?><button class="flash-x" aria-label="Dismiss" data-dismiss><?= icon('x') ?></button></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
    <footer class="foot">InfraPilot <?= e(IP_VERSION) ?> · MIT licensed · times shown in <?= e(Settings::get('timezone')) ?></footer>
  </div>
</div>
<div class="modal" id="confirm-modal" hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
    <h3 id="confirm-title">Are you sure?</h3>
    <p id="confirm-text"></p>
    <div class="modal-actions"><button class="btn ghost" data-confirm-cancel>Cancel</button><button class="btn danger" data-confirm-ok>Confirm</button></div>
  </div>
</div>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
