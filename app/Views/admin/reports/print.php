<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title><?= e($r['title']) ?></title>
<link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>">
<style>body{font-size:11px}table{font-size:10.5px}@media print{.d-print-none{display:none!important}@page{margin:12mm}}</style>
</head><body class="p-4">
<div class="d-print-none mb-3"><button class="btn btn-primary btn-sm" data-print>Print</button></div>
<div class="d-flex justify-content-between align-items-end border-bottom pb-2 mb-3">
  <div><div class="text-uppercase small text-muted"><?= e(setting('library_name')) ?></div><h1 class="h4 mb-0"><?= e($r['title']) ?></h1>
    <div class="small text-muted"><?= ($f['from'] || $f['to']) ? 'Period: ' . e($f['from'] ?: 'beginning') . ' to ' . e($f['to'] ?: 'today') . ' · ' : '' ?><?= $f['status'] ? 'Status: ' . e($f['status']) . ' · ' : '' ?>Generated <?= e(fmt_datetime(\App\Core\Clock::nowSql())) ?> by <?= e(full_name(auth_user())) ?></div></div>
  <div class="small text-end"><?php foreach ($r['summary'] as $k => $v): ?><div><?= e($k) ?>: <strong><?= e((string) $v) ?></strong></div><?php endforeach; ?></div>
</div>
<table class="table table-sm table-bordered">
  <thead><tr><?php foreach ($r['headers'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
  <tbody><?php foreach ($r['rows'] as $row): ?><tr><?php foreach (array_values($row) as $i => $v): ?><td<?= in_array($i, $r['numeric'], true) ? ' class="text-end"' : '' ?>><?= e((string) ($v ?? '')) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
  <?php if (!$r['rows']): ?><tr><td colspan="<?= count($r['headers']) ?>">No records.</td></tr><?php endif; ?></tbody>
</table>
<p class="small text-muted"><?= count($r['rows']) ?> row(s).</p>
<script src="<?= asset('js/labels.js') ?>"></script>
</body></html>
