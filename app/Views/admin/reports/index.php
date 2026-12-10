<?php $this->layout('app', ['title' => 'Reports', 'breadcrumbs' => ['Dashboard' => '/admin', 'Reports' => null]]);
$icons = ['Books' => 'book', 'Students' => 'people', 'Transactions' => 'arrow-left-right', 'Financial' => 'cash-coin', 'Appointments' => 'calendar-check']; ?>
<p class="text-muted small">Every report is generated live from the database. Filter by date range, status, category or keyword, then view on screen, print, or export to CSV, Excel or PDF.</p>
<div class="row g-4">
  <?php foreach ($groups as $g => $items): ?>
    <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header"><i class="bi bi-<?= $icons[$g] ?? 'file-text' ?> me-2"></i><?= e($g) ?></div>
      <div class="list-group list-group-flush"><?php foreach ($items as $k => $l): ?><a class="list-group-item list-group-item-action small" href="/admin/reports/<?= e($k) ?>"><?= e($l) ?></a><?php endforeach; ?></div></div></div>
  <?php endforeach; ?>
</div>
