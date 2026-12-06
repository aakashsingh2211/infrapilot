<!doctype html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'InfraPilot') ?> · InfraPilot</title>
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<script src="<?= e(asset('theme.js')) ?>"></script>
</head>
<body class="plain">
<?= InfraPilot\Core\View::partial('partials/icons') ?>
<div class="plain-wrap">
  <div class="plain-brand"><?= icon('logo', 'brand-mark') ?><span><strong>InfraPilot</strong><small>Your Infrastructure. One Dashboard. Complete Visibility.</small></span></div>
  <?php foreach (($flash ?? []) as [$type, $msg]): ?>
    <div class="flash flash-<?= e($type) ?>" role="status"><?= e($msg) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
  <p class="plain-foot">InfraPilot <?= e(IP_VERSION) ?> · Open source (MIT)</p>
</div>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
