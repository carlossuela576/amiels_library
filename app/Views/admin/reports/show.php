<?php
$this->layout('app', ['title' => $r['title'], 'breadcrumbs' => ['Dashboard' => '/admin', 'Reports' => '/admin/reports', $r['title'] => null]]);
$q = fn (array $m) => e(qs($m));
?>
<?php $this->start('actions'); ?>
  <div class="btn-group btn-group-sm">
    <a class="btn btn-outline-secondary" href="<?= $q(['format' => 'print']) ?>" target="_blank"><i class="bi bi-printer me-1"></i>Print</a>
    <a class="btn btn-outline-secondary" href="<?= $q(['format' => 'csv']) ?>"><i class="bi bi-filetype-csv me-1"></i>CSV</a>
    <a class="btn btn-outline-secondary" href="<?= $q(['format' => 'xls']) ?>"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
    <a class="btn btn-outline-secondary" href="<?= $q(['format' => 'pdf']) ?>" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
  </div>
<?php $this->stop(); ?>
<form class="card card-body mb-3" method="get"><div class="row g-2 align-items-end">
  <div class="col-6 col-md-2"><label class="form-label small" for="from">From</label><input type="date" class="form-control form-control-sm" id="from" name="from" value="<?= e($f['from']) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="to">To</label><input type="date" class="form-control form-control-sm" id="to" name="to" value="<?= e($f['to']) ?>"></div>
  <?php if ($statuses): ?><div class="col-6 col-md-2"><label class="form-label small" for="status">Status</label><select class="form-select form-select-sm" id="status" name="status"><option value="">Any</option><?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>"<?= $f['status'] === $s ? ' selected' : '' ?>><?= e(label($s)) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="col-6 col-md-2"><label class="form-label small" for="category">Book category</label><select class="form-select form-select-sm" id="category" name="category"><option value="">Any</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $f['category'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="q">Keyword</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($f['q']) ?>"></div>
  <div class="col-6 col-md-1"><div class="form-check"><input class="form-check-input" type="checkbox" id="mask" name="mask" value="1"<?= $f['mask'] ? ' checked' : '' ?>><label class="form-check-label small" for="mask" title="Hide parts of e-mail addresses and phone numbers">Mask</label></div></div>
  <div class="col-6 col-md-1"><button class="btn btn-sm btn-primary w-100">Apply</button></div>
</div><div class="form-text">Filters that do not apply to this report are ignored. Date range applies to the report's main date (loan date, payment date, etc.).</div></form>
<?php if ($r['summary']): ?><div class="d-flex flex-wrap gap-3 mb-3"><?php foreach ($r['summary'] as $k => $v): ?><div class="card card-body py-2 px-3"><div class="small text-muted"><?= e($k) ?></div><div class="fw-bold"><?= e((string) $v) ?></div></div><?php endforeach; ?></div><?php endif; ?>
<div class="card">
  <?php if ($r['rows']): ?>
  <div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0 datatable">
    <thead><tr><?php foreach ($r['headers'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($r['rows'] as $row): ?><tr><?php foreach (array_values($row) as $i => $v): ?><td class="small<?= in_array($i, $r['numeric'], true) ? ' text-end' : '' ?>"><?= e((string) ($v ?? '')) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'bar-chart', 'message' => 'No records match these filters.']) ?><?php endif; ?>
</div>
<p class="small text-muted mt-2"><?= count($r['rows']) ?> row(s) · generated <?= e(fmt_datetime(\App\Core\Clock::nowSql())) ?></p>
