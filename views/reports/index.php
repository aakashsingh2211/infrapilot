<?php
$desc = [
    'daily' => 'Fleet status, availability, alerts opened, worst performers and disks above 80% for the last 24 hours. Can also be emailed daily (bin/report.php).',
    'availability' => 'Availability and response time per device and per check over the last 7 days (or a custom range).',
    'uptime' => 'Uptime percentage for every device over the last 30 days (or a custom range).',
    'incidents' => 'Every critical alert in the period with acknowledgement and time-to-resolve.',
    'disks' => 'Current capacity, used and free space for every monitored volume, fullest first.',
];
$icons = ['daily' => 'dashboard', 'availability' => 'pulse', 'uptime' => 'shield', 'incidents' => 'alert', 'disks' => 'disk'];
?>
<section class="grid g-3">
  <?php foreach ($types as $key => $label): ?>
    <div class="panel report-card">
      <div class="panel-b">
        <div class="k-label"><?= icon($icons[$key]) ?> <?= e($label) ?></div>
        <p class="muted"><?= e($desc[$key]) ?></p>
        <div class="toolbar">
          <a class="btn sm" href="<?= e(url('/reports/view?type=' . $key)) ?>">Open</a>
          <a class="btn sm ghost" href="<?= e(url('/reports/view?type=' . $key . '&format=csv')) ?>"><?= icon('download') ?> CSV</a>
          <a class="btn sm ghost" href="<?= e(url('/reports/view?type=' . $key . '&format=print')) ?>" target="_blank" rel="noopener"><?= icon('printer') ?> Print</a>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</section>
