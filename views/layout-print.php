<!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<title><?= e($title ?? 'Report') ?> · InfraPilot</title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body class="print">
<?= InfraPilot\Core\View::partial('partials/icons') ?>
<div class="print-head">
  <div class="plain-brand"><?= icon('logo', 'brand-mark') ?><span><strong>InfraPilot</strong><small><?= e($org ?? '') ?></small></span></div>
  <button class="btn no-print" data-print><?= icon('printer') ?> Print / Save as PDF</button>
</div>
<?= $content ?>
<p class="muted small">Generated <?= e(fmt_time(now_utc(), 'Y-m-d H:i T')) ?> by InfraPilot <?= e(IP_VERSION) ?></p>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
