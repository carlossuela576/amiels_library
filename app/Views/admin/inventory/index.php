<?php $this->layout('app', ['title' => 'Inventory', 'breadcrumbs' => ['Dashboard' => '/admin', 'Inventory' => null]]); $g = fn ($k) => $_GET[$k] ?? ''; ?>
<?php $this->start('actions'); ?>
  <a class="btn btn-outline-primary btn-sm" href="/admin/stocktake"><i class="bi bi-clipboard-check me-1"></i>Stocktaking</a>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/inventory/export<?= e(qs(['page' => null])) ?>"><i class="bi bi-download me-1"></i>Export CSV</a>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/labels" target="_blank"><i class="bi bi-upc me-1"></i>Labels (latest 60)</a>
<?php $this->stop(); ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-sm <?= $g('status') === '' ? 'btn-dark' : 'btn-light' ?>" href="/admin/inventory">All <span class="badge text-bg-secondary"><?= array_sum($counts) ?></span></a>
  <?php foreach (\App\Services\CopyStatusService::STATUSES as $s): if (empty($counts[$s])) { continue; } ?>
    <a class="btn btn-sm <?= $g('status') === $s ? 'btn-dark' : 'btn-light' ?>" href="/admin/inventory?status=<?= $s ?>"><?= e(label($s)) ?> <span class="badge text-bg-secondary"><?= (int) $counts[$s] ?></span></a>
  <?php endforeach; ?>
</div>
<form class="card card-body mb-3" method="get"><input type="hidden" name="status" value="<?= e($g('status')) ?>">
  <div class="row g-2 align-items-end">
    <div class="col-md-5"><label class="form-label small" for="q">Barcode, accession no. or title</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($g('q')) ?>" data-autofocus></div>
    <div class="col-md-3"><label class="form-label small" for="location">Location</label><select class="form-select form-select-sm" id="location" name="location" data-auto><option value="">All</option>
      <?php foreach ($locations as $l): ?><option value="<?= (int) $l['id'] ?>"<?= (string) $g('location') === (string) $l['id'] ? ' selected' : '' ?>><?= e($l['branch'] . ' — ' . $l['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small" for="condition">Condition</label><select class="form-select form-select-sm" id="condition" name="condition" data-auto><option value="">Any</option>
      <?php foreach (['new', 'good', 'fair', 'poor', 'damaged'] as $c): ?><option<?= $g('condition') === $c ? ' selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Search</button></div>
  </div>
</form>
<div class="card mb-4">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
    <thead><tr><th>Accession</th><th>Barcode</th><th>Title</th><th>Location</th><th>Condition</th><th>Status</th><th>Last seen</th></tr></thead><tbody>
    <?php foreach ($list->items as $c): ?>
      <tr><td class="font-monospace small"><a href="/admin/copies/<?= (int) $c['id'] ?>"><?= e($c['accession_no']) ?></a></td><td class="font-monospace small"><?= e($c['barcode']) ?></td>
        <td class="small"><a href="/admin/books/<?= (int) $c['book_id'] ?>"><?= e($c['title']) ?></a></td><td class="small"><?= e(($c['location'] ?? '—') . ($c['shelf'] ? ' · ' . $c['shelf'] : '')) ?></td>
        <td class="small"><?= e(label($c['condition'])) ?></td><td><?= status_badge($c['status']) ?></td><td class="small"><?= e(fmt_date($c['last_seen_at'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'boxes', 'message' => 'No copies match.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
<div class="card mt-4"><div class="card-header">Recent inventory activity</div><ul class="list-group list-group-flush small">
  <?php foreach ($logs as $l): ?><li class="list-group-item d-flex justify-content-between gap-2"><span><strong><?= e(label($l['action'])) ?></strong> · <?= e($l['title'] ?? '') ?> <span class="font-monospace text-muted"><?= e($l['barcode'] ?? '') ?></span> — <?= e($l['details'] ?? '') ?></span><span class="text-muted text-nowrap"><?= e($l['username'] ?? 'system') ?> · <?= e(fmt_datetime($l['created_at'])) ?></span></li><?php endforeach; ?>
  <?php if (!$logs): ?><li class="list-group-item text-muted">No activity.</li><?php endif; ?></ul></div>
