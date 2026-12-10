<?php
$this->layout('app', ['title' => $b['title'], 'breadcrumbs' => ['Dashboard' => '/admin', 'Books' => '/admin/books', $b['title'] => null]]);
$archived = $b['status'] === 'archived';
?>
<?php $this->start('actions'); ?>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/books/<?= (int) $b['id'] ?>/edit"><i class="bi bi-pencil me-1"></i>Edit</a>
  <?php if ($copies): ?><a class="btn btn-outline-secondary btn-sm" href="/admin/labels?book=<?= (int) $b['id'] ?>" target="_blank"><i class="bi bi-upc me-1"></i>Print labels</a><?php endif; ?>
  <a class="btn btn-outline-secondary btn-sm" href="/catalog/<?= (int) $b['id'] ?>" target="_blank"><i class="bi bi-box-arrow-up-right me-1"></i>Public view</a>
  <?php if ($archived): ?>
    <form class="d-inline" method="post" action="/admin/books/<?= (int) $b['id'] ?>/restore"><?= csrf_field() ?><button class="btn btn-outline-success btn-sm">Restore</button></form>
  <?php else: ?>
    <form class="d-inline" method="post" action="/admin/books/<?= (int) $b['id'] ?>/archive" data-confirm="Archive “<?= e($b['title']) ?>”? It will be hidden from the catalogue. Pending requests and waiting reservations will be cancelled. Titles with copies on loan cannot be archived." data-reason="Reason for archiving" data-confirm-class="btn-danger" data-confirm-text="Archive"><?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><i class="bi bi-archive me-1"></i>Archive</button></form>
  <?php endif; ?>
<?php $this->stop(); ?>
<?php if ($archived): ?><div class="alert alert-secondary">This title is archived (<?= e(fmt_date($b['archived_at'])) ?>) and hidden from the public catalogue.</div><?php endif; ?>
<div class="row g-4">
  <div class="col-lg-3 text-center"><img src="<?= e(cover_url($b['cover_path'])) ?>" alt="Cover of <?= e($b['title']) ?>" class="img-fluid rounded shadow-sm" style="max-height:320px"></div>
  <div class="col-lg-9">
    <h2 class="h4 serif mb-0"><?= e($b['title']) ?></h2>
    <?php if ($b['subtitle']): ?><div class="text-muted"><?= e($b['subtitle']) ?></div><?php endif; ?>
    <div class="mb-3"><?= e($authors) ?></div>
    <dl class="row small">
      <dt class="col-sm-3 text-muted fw-normal">ISBN</dt><dd class="col-sm-9 font-monospace"><?= e($b['isbn'] ?? '—') ?></dd>
      <dt class="col-sm-3 text-muted fw-normal">Publisher / year</dt><dd class="col-sm-9"><?= e(($b['publisher'] ?? '—') . ($b['publication_year'] ? ', ' . $b['publication_year'] : '') . ($b['edition'] ? ' · ' . $b['edition'] . ' ed.' : '')) ?></dd>
      <dt class="col-sm-3 text-muted fw-normal">Category / collection</dt><dd class="col-sm-9"><?= e(($b['category'] ?? '—') . ' · ' . $b['collection_type']) ?><?= (int) $b['is_loanable'] ? '' : ' <span class="badge text-bg-warning text-dark">In-library use only</span>' ?></dd>
      <dt class="col-sm-3 text-muted fw-normal">Call number</dt><dd class="col-sm-9"><?= e($b['call_number'] ?? '—') ?></dd>
      <dt class="col-sm-3 text-muted fw-normal">Subjects / tags</dt><dd class="col-sm-9"><?= e(trim($subjects . ($tags ? ' · ' . $tags : '')) ?: '—') ?></dd>
      <dt class="col-sm-3 text-muted fw-normal">Reservations</dt><dd class="col-sm-9"><?= (int) $b['holds_allowed'] ? 'Allowed' : 'Not allowed' ?> · borrowed <?= (int) $loans ?> time(s) in total</dd>
    </dl>
    <?php if ($b['description']): ?><p class="small"><?= nl2br(e($b['description'])) ?></p><?php endif; ?>
  </div>
</div>

<div class="card my-4">
  <div class="card-header d-flex justify-content-between align-items-center"><span>Copies (<?= count($copies) ?>)</span>
    <?php if (!$archived): ?><button class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#addCopies"><i class="bi bi-plus-lg me-1"></i>Add copies</button><?php endif; ?></div>
  <div class="collapse<?= has_errors() ? ' show' : '' ?>" id="addCopies"><div class="card-body bg-light border-bottom">
    <form method="post" action="/admin/books/<?= (int) $b['id'] ?>/copies" class="row g-2 align-items-end" novalidate><?= csrf_field() ?>
      <div class="col-4 col-md-1"><label class="form-label small" for="count">Count</label><input type="number" class="form-control form-control-sm<?= is_invalid('count') ?>" id="count" name="count" value="<?= old('count', '1') ?>" min="1" max="200"></div>
      <div class="col-8 col-md-2"><label class="form-label small" for="barcode">Barcode</label><input class="form-control form-control-sm<?= is_invalid('barcode') ?>" id="barcode" name="barcode" value="<?= old('barcode') ?>" placeholder="auto"><?= field_error('barcode') ?></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="accession_no">Accession no.</label><input class="form-control form-control-sm" id="accession_no" name="accession_no" value="<?= old('accession_no') ?>" placeholder="auto"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="location_id">Location</label><select class="form-select form-select-sm" id="location_id" name="location_id"><option value="">—</option>
        <?php foreach ($locations as $l): ?><option value="<?= (int) $l['id'] ?>"><?= e($l['branch'] . ' — ' . $l['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-4 col-md-1"><label class="form-label small" for="shelf">Shelf</label><input class="form-control form-control-sm" id="shelf" name="shelf" value="<?= old('shelf') ?>"></div>
      <div class="col-4 col-md-1"><label class="form-label small" for="acquisition_cost">Cost ₱</label><input class="form-control form-control-sm<?= is_invalid('acquisition_cost') ?>" id="acquisition_cost" name="acquisition_cost" value="<?= old('acquisition_cost') ?>"></div>
      <div class="col-4 col-md-1"><label class="form-label small" for="condition">Condition</label><select class="form-select form-select-sm" id="condition" name="condition"><?php foreach (['new', 'good', 'fair', 'poor'] as $c): ?><option><?= $c ?></option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="acquisition_date">Acquired</label><input type="date" class="form-control form-control-sm" id="acquisition_date" name="acquisition_date" value="<?= old('acquisition_date') ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="source">Source</label><select class="form-select form-select-sm" id="source" name="source"><?php foreach (['purchase', 'donation', 'exchange', 'other'] as $c): ?><option><?= $c ?></option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="supplier">Supplier / donor</label><input class="form-control form-control-sm" id="supplier" name="supplier" value="<?= old('supplier') ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="invoice_no">Invoice no.</label><input class="form-control form-control-sm" id="invoice_no" name="invoice_no" value="<?= old('invoice_no') ?>"></div>
      <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Add</button></div>
    </form>
    <div class="form-text">When adding several copies, barcodes and accession numbers are always generated. New copies are offered to waiting reservations first.</div>
  </div></div>
  <?php if ($copies): ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Accession</th><th>Barcode</th><th>Location</th><th>Condition</th><th>Status</th><th>Borrower / due</th><th></th></tr></thead><tbody>
    <?php foreach ($copies as $c): $h = $c['holder'] ? explode('|', $c['holder']) : null; ?>
      <tr><td class="font-monospace small"><?= e($c['accession_no']) ?></td><td class="font-monospace small"><?= e($c['barcode']) ?></td>
        <td class="small"><?= e(($c['location'] ?? '—') . ($c['shelf'] ? ' · ' . $c['shelf'] : '')) ?></td><td class="small"><?= e(label($c['condition'])) ?></td>
        <td><?= status_badge($c['status']) ?></td>
        <td class="small"><?php if ($h): ?><a href="/admin/students/<?= (int) $h[2] ?>"><?= e($h[0]) ?></a> · <?= e(fmt_date($h[1])) ?><?php endif; ?></td>
        <td class="text-end"><a class="btn btn-sm btn-light" href="/admin/copies/<?= (int) $c['id'] ?>">Manage</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><div class="card-body text-muted small">No copies yet. Add copies so this title can be borrowed.</div><?php endif; ?>
</div>

<div class="row g-4">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span>Reservation queue</span>
      <?php if ($queue): ?><form method="post" action="/admin/books/<?= (int) $b['id'] ?>/process-queue"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary" title="Allocate any available copy to the next waiting borrower">Process queue</button></form><?php endif; ?></div>
    <ol class="list-group list-group-flush list-group-numbered small">
      <?php foreach ($queue as $q): ?><li class="list-group-item d-flex justify-content-between"><span class="ms-2 me-auto"><?= e($q['first_name'] . ' ' . $q['last_name']) ?> <span class="text-muted"><?= e($q['student_no']) ?></span><br><span class="text-muted">since <?= e(fmt_datetime($q['queued_at'])) ?></span></span><?= status_badge($q['status']) ?></li><?php endforeach; ?>
      <?php if (!$queue): ?><li class="list-group-item text-muted">No one is waiting.</li><?php endif; ?></ol></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Open requests</div><ul class="list-group list-group-flush small">
      <?php foreach ($requests as $r): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($r['first_name'] . ' ' . $r['last_name']) ?> · <?= e(fmt_datetime($r['created_at'])) ?></span><?= status_badge($r['status']) ?></li><?php endforeach; ?>
      <?php if (!$requests): ?><li class="list-group-item text-muted">No open requests.</li><?php endif; ?></ul>
      <?php if ($requests): ?><div class="card-footer"><a class="small" href="/admin/requests">Go to borrowing requests</a></div><?php endif; ?></div></div>
</div>
<?php if ($acquisitions): ?>
<div class="card mt-4"><div class="card-header">Acquisition records</div><div class="table-responsive"><table class="table table-sm mb-0">
  <thead><tr><th>Date</th><th>Copies</th><th>Source</th><th>Supplier</th><th>Invoice</th><th class="text-end">Unit</th><th class="text-end">Total</th></tr></thead><tbody>
  <?php foreach ($acquisitions as $a): ?><tr><td class="small"><?= e(fmt_date($a['acquired_on'])) ?></td><td><?= (int) $a['copies_added'] ?></td><td class="small"><?= e(label($a['source'])) ?></td><td class="small"><?= e($a['supplier'] ?? '—') ?></td><td class="small"><?= e($a['invoice_no'] ?? '—') ?></td><td class="text-end small"><?= $a['unit_cost'] !== null ? e(money($a['unit_cost'])) : '—' ?></td><td class="text-end small"><?= $a['total_cost'] !== null ? e(money($a['total_cost'])) : '—' ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<?php endif; ?>
