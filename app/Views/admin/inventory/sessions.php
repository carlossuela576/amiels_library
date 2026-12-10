<?php $this->layout('app', ['title' => 'Stocktaking', 'breadcrumbs' => ['Dashboard' => '/admin', 'Inventory' => '/admin/inventory', 'Stocktaking' => null]]); ?>
<div class="row g-4">
  <div class="col-lg-8"><div class="card">
    <?php if ($rows): ?>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th>Session</th><th>Scope</th><th>Started</th><th class="text-center">Scanned</th><th class="text-center">Issues</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($rows as $s): ?><tr><td><a class="fw-semibold" href="/admin/stocktake/<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a></td><td class="small"><?= e($s['location'] ?? 'Whole library') ?></td>
        <td class="small"><?= e(fmt_datetime($s['started_at'])) ?><div class="text-muted"><?= e($s['username'] ?? '') ?></div></td><td class="text-center"><?= (int) $s['scanned'] ?></td>
        <td class="text-center<?= (int) $s['issues'] ? ' text-danger fw-semibold' : '' ?>"><?= (int) $s['issues'] ?></td><td><?= status_badge($s['status']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php else: ?><?= $this->partial('empty', ['icon' => 'clipboard-check', 'message' => 'No stocktaking sessions yet.']) ?><?php endif; ?>
  </div></div>
  <div class="col-lg-4"><div class="card"><div class="card-header">Start a stocktake</div><div class="card-body">
    <form method="post" action="/admin/stocktake" novalidate><?= csrf_field() ?>
      <div class="mb-2"><label class="form-label small" for="name">Name *</label><input class="form-control form-control-sm<?= is_invalid('name') ?>" id="name" name="name" value="<?= old('name', 'Stocktake ' . date('M Y')) ?>" required><?= field_error('name') ?></div>
      <div class="mb-2"><label class="form-label small" for="location_id">Scope</label><select class="form-select form-select-sm" id="location_id" name="location_id"><option value="">Whole library</option>
        <?php foreach ($locations as $l): ?><option value="<?= (int) $l['id'] ?>"><?= e($l['branch'] . ' — ' . $l['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label small" for="notes">Notes</label><textarea class="form-control form-control-sm" id="notes" name="notes" rows="2"></textarea></div>
      <button class="btn btn-primary btn-sm">Open session</button>
    </form>
    <p class="small text-muted mt-3 mb-0">Scan every copy on the shelves. Copies expected on the shelf but not scanned can be marked <em>missing</em> when you close the session. A missing copy that turns up later is marked found automatically when scanned.</p>
  </div></div></div>
</div>
