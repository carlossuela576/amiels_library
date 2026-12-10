<?php
$this->layout('app', ['title' => 'Copy ' . $c['barcode'], 'breadcrumbs' => ['Dashboard' => '/admin', 'Books' => '/admin/books', $c['title'] => '/admin/books/' . $c['book_id'], $c['barcode'] => null]]);
$v = fn ($k) => old($k, $c[$k] ?? '');
?>
<?php $this->start('actions'); ?><a class="btn btn-outline-secondary btn-sm" href="/admin/labels?ids=<?= (int) $c['id'] ?>" target="_blank"><i class="bi bi-upc me-1"></i>Print label</a><?php $this->stop(); ?>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card mb-4"><div class="card-header d-flex justify-content-between"><span>Copy details</span><?= status_badge($c['status']) ?></div><div class="card-body">
      <div class="text-center mb-3"><img src="/admin/barcode/<?= e(rawurlencode($c['barcode'])) ?>" alt="Barcode <?= e($c['barcode']) ?>" style="max-height:70px"></div>
      <form method="post" action="/admin/copies/<?= (int) $c['id'] ?>" class="row g-3" novalidate><?= csrf_field() ?>
        <div class="col-md-6"><label class="form-label" for="barcode">Barcode *</label><input class="form-control font-monospace<?= is_invalid('barcode') ?>" id="barcode" name="barcode" value="<?= $v('barcode') ?>" required><?= field_error('barcode') ?></div>
        <div class="col-md-6"><label class="form-label" for="accession_no">Accession no. *</label><input class="form-control font-monospace<?= is_invalid('accession_no') ?>" id="accession_no" name="accession_no" value="<?= $v('accession_no') ?>" required><?= field_error('accession_no') ?></div>
        <div class="col-md-6"><label class="form-label" for="location_id">Location</label><select class="form-select" id="location_id" name="location_id"><option value="">—</option>
          <?php foreach ($locations as $l): ?><option value="<?= (int) $l['id'] ?>"<?= (string) $v('location_id') === (string) $l['id'] ? ' selected' : '' ?>><?= e($l['branch'] . ' — ' . $l['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label" for="shelf">Shelf</label><input class="form-control" id="shelf" name="shelf" value="<?= $v('shelf') ?>"></div>
        <div class="col-md-3"><label class="form-label" for="condition">Condition</label><select class="form-select" id="condition" name="condition">
          <?php foreach (['new', 'good', 'fair', 'poor', 'damaged'] as $o): ?><option<?= $v('condition') === $o ? ' selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label" for="acquisition_date">Acquired on</label><input type="date" class="form-control" id="acquisition_date" name="acquisition_date" value="<?= $v('acquisition_date') ?>"></div>
        <div class="col-md-6"><label class="form-label" for="acquisition_cost">Cost (₱) — used for lost-item charges</label><input class="form-control<?= is_invalid('acquisition_cost') ?>" id="acquisition_cost" name="acquisition_cost" value="<?= $v('acquisition_cost') ?>"><?= field_error('acquisition_cost') ?></div>
        <div class="col-12"><label class="form-label" for="notes">Notes</label><input class="form-control" id="notes" name="notes" value="<?= $v('notes') ?>" maxlength="255"></div>
        <div class="col-12"><button class="btn btn-primary">Save copy</button></div>
      </form>
    </div></div>
    <div class="card"><div class="card-header">Loan history</div><div class="table-responsive"><table class="table table-sm mb-0">
      <thead><tr><th>Borrower</th><th>Out</th><th>Due</th><th>Returned</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($loans as $l): ?><tr><td class="small"><a href="/admin/students/<?= (int) $l['uid'] ?>"><?= e($l['first_name'] . ' ' . $l['last_name']) ?></a></td><td class="small"><?= e(fmt_date($l['checked_out_at'])) ?></td><td class="small"><?= e(fmt_date($l['due_at'])) ?></td><td class="small"><?= e(fmt_date($l['returned_at'])) ?></td><td><?= status_badge($l['status']) ?></td></tr><?php endforeach; ?>
      <?php if (!$loans): ?><tr><td colspan="5" class="small text-muted p-3">Never borrowed.</td></tr><?php endif; ?>
    </tbody></table></div></div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-4"><div class="card-header">Change status</div><div class="card-body">
      <?php if ($manual): ?>
        <form method="post" action="/admin/copies/<?= (int) $c['id'] ?>/status" class="row g-2"><?= csrf_field() ?>
          <div class="col-12"><label class="form-label small" for="status">New status</label><select class="form-select" id="status" name="status">
            <?php foreach ($manual as $s): ?><option value="<?= e($s) ?>"><?= e(label($s)) ?><?= $s === 'available' && in_array($c['status'], ['lost', 'missing'], true) ? ' (found)' : '' ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label small" for="reason">Reason *</label><input class="form-control" id="reason" name="reason" required maxlength="255"></div>
          <div class="col-12"><button class="btn btn-outline-primary">Update status</button></div>
        </form>
        <p class="small text-muted mt-2 mb-0">Copies returned to “available” are first offered to the next waiting reservation.</p>
      <?php else: ?>
        <p class="small text-muted mb-0">The status of a <?= e(label($c['status'])) ?> copy changes only through circulation (returns, declaring loans lost).<?= in_array($c['status'], ['borrowed', 'overdue'], true) ? ' <a href="/admin/returns">Go to returns</a>.' : '' ?></p>
      <?php endif; ?>
    </div></div>
    <div class="card mb-4"><div class="card-header">Status history</div><ul class="list-group list-group-flush small">
      <?php foreach ($history as $h): ?><li class="list-group-item"><span class="text-muted"><?= e($h['from_status'] ? label($h['from_status']) : 'New') ?></span> → <strong><?= e(label($h['to_status'])) ?></strong><div class="text-muted"><?= e($h['reason'] ?? '') ?> · <?= e($h['username'] ?? 'system') ?> · <?= e(fmt_datetime($h['changed_at'])) ?></div></li><?php endforeach; ?></ul></div>
    <div class="card"><div class="card-header">Inventory log</div><ul class="list-group list-group-flush small">
      <?php foreach ($logs as $h): ?><li class="list-group-item"><strong><?= e(label($h['action'])) ?></strong> <?= e($h['details'] ?? '') ?><div class="text-muted"><?= e($h['username'] ?? 'system') ?> · <?= e(fmt_datetime($h['created_at'])) ?></div></li><?php endforeach; ?>
      <?php if (!$logs): ?><li class="list-group-item text-muted">No entries.</li><?php endif; ?></ul></div>
  </div>
</div>
