<?php
$this->layout('app', ['title' => $s['name'], 'scripts' => ['stocktake.js'], 'breadcrumbs' => ['Dashboard' => '/admin', 'Stocktaking' => '/admin/stocktake', $s['name'] => null]]);
$open = $s['status'] === 'open';
$colors = ['verified' => 'success', 'duplicate' => 'secondary', 'damaged' => 'danger', 'wrong_location' => 'warning', 'unexpected_status' => 'warning', 'not_found_in_system' => 'danger'];
?>
<div class="row g-4">
  <div class="col-lg-7">
    <?php if ($open): ?>
    <div class="card mb-4"><div class="card-header">Scan copies</div><div class="card-body">
      <form method="post" action="/admin/stocktake/<?= (int) $s['id'] ?>/scan" id="scanForm" class="row g-2 align-items-end" data-no-loading><?= csrf_field() ?>
        <div class="col-md-6"><label class="form-label small" for="code">Barcode / accession no.</label><input class="form-control form-control-lg font-monospace" id="code" name="code" autocomplete="off" data-autofocus required></div>
        <div class="col-md-3"><label class="form-label small" for="note">Note</label><input class="form-control" id="note" name="note" maxlength="255"></div>
        <div class="col-md-3"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="damaged" name="damaged" value="1"><label class="form-check-label small" for="damaged">Damaged</label></div><button class="btn btn-primary w-100">Record</button></div>
      </form>
      <div id="scanFeed" class="mt-3 small" aria-live="polite"></div>
      <p class="form-text mb-0">USB/Bluetooth barcode scanners work as a keyboard: scan and the code is submitted automatically (Enter).</p>
    </div></div>
    <?php endif; ?>
    <div class="card"><div class="card-header">Scanned (<span id="scanCount"><?= count($records) ?></span>)</div>
      <div class="table-responsive" style="max-height:480px"><table class="table table-sm mb-0"><thead><tr><th>Code</th><th>Title</th><th>Result</th><th>Time</th></tr></thead><tbody id="scanRows">
      <?php foreach ($records as $r): ?><tr><td class="font-monospace small"><?= e($r['scanned_code']) ?></td><td class="small"><?= e($r['title'] ?? '—') ?><?= $r['note'] ? '<div class="text-muted">' . e($r['note']) . '</div>' : '' ?></td>
        <td><span class="badge text-bg-<?= $colors[$r['result']] ?? 'secondary' ?>"><?= e(label($r['result'])) ?></span></td><td class="small"><?= e(date('g:i A', strtotime($r['scanned_at']))) ?></td></tr><?php endforeach; ?>
      </tbody></table></div></div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-4"><div class="card-body small">
      <div class="d-flex justify-content-between"><strong><?= e($s['location'] ?? 'Whole library') ?></strong><?= status_badge($s['status']) ?></div>
      <div class="text-muted">Opened <?= e(fmt_datetime($s['started_at'])) ?><?= $s['closed_at'] ? ' · closed ' . e(fmt_datetime($s['closed_at'])) : '' ?></div>
      <?php if ($s['notes']): ?><p class="mt-2 mb-0"><?= e($s['notes']) ?></p><?php endif; ?>
    </div></div>
    <div class="card"><div class="card-header"><?= $open ? 'Not yet scanned' : 'Not scanned' ?> (<?= count($unscanned) ?>)</div>
      <ul class="list-group list-group-flush small" style="max-height:360px;overflow:auto">
        <?php foreach (array_slice($unscanned, 0, 300) as $c): ?><li class="list-group-item d-flex justify-content-between gap-2"><span class="text-truncate"><?= e($c['title']) ?></span><span class="font-monospace text-muted"><?= e($c['barcode']) ?></span></li><?php endforeach; ?>
        <?php if (!$unscanned): ?><li class="list-group-item text-success">Every expected copy has been scanned.</li><?php endif; ?>
      </ul>
      <?php if ($open): ?><div class="card-footer">
        <form method="post" action="/admin/stocktake/<?= (int) $s['id'] ?>/close" data-confirm="Close this stocktaking session? Scanning will no longer be possible." data-confirm-text="Close session"><?= csrf_field() ?>
          <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="mark_missing" name="mark_missing" value="1"><label class="form-check-label small" for="mark_missing">Mark the <?= count($unscanned) ?> unscanned cop(ies) as <strong>missing</strong></label></div>
          <button class="btn btn-outline-danger btn-sm">Close session</button>
        </form></div><?php endif; ?>
    </div>
  </div>
</div>
