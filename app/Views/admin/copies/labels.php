<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Barcode labels</title>
<link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head><body class="bg-white p-3 labels-page">
<div class="d-print-none d-flex gap-2 align-items-center mb-3">
  <button class="btn btn-primary btn-sm" data-print>Print labels</button><span class="small text-muted"><?= count($rows) ?> label(s). Use A4, 100% scale, no margins header/footer.</span>
</div>
<div class="label-grid">
  <?php foreach ($rows as $r): ?>
    <div class="label-cell">
      <div class="label-lib"><?= e(setting('library_name')) ?></div>
      <div class="label-title"><?= e(mb_strimwidth($r['title'], 0, 48, '…')) ?></div>
      <div class="label-code"><?= $r['svg'] ?></div>
      <div class="label-meta"><?= e($r['call_number'] ?? '') ?> · Acc. <?= e($r['accession_no']) ?></div>
    </div>
  <?php endforeach; ?>
  <?php if (!$rows): ?><p>No copies selected.</p><?php endif; ?>
</div>
<script src="<?= asset('js/labels.js') ?>"></script>
</body></html>
