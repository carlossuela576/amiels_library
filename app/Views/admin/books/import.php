<?php
use App\Services\CatalogService;
$this->layout('app', ['title' => 'Import books from CSV', 'breadcrumbs' => ['Dashboard' => '/admin', 'Books' => '/admin/books', 'Import' => null]]);
?>
<div class="row g-4">
  <div class="col-lg-6">
    <form method="post" action="/admin/books/import" enctype="multipart/form-data" class="card"><div class="card-body"><?= csrf_field() ?>
      <label class="form-label" for="csv">CSV file (UTF-8, max 2,000 rows, 5 MB)</label>
      <input type="file" class="form-control mb-3" id="csv" name="csv" accept=".csv,text/csv" required>
      <button class="btn btn-primary" data-loading>Import</button>
      <a class="btn btn-link" href="/admin/books/template"><i class="bi bi-download me-1"></i>Download template</a>
    </div></form>
    <?php if ($result): ?>
    <div class="card mt-4"><div class="card-header">Last import result</div><div class="card-body">
      <p class="mb-2"><strong><?= (int) $result['created'] ?></strong> title(s) and <strong><?= (int) $result['copies'] ?></strong> cop(ies) created.</p>
      <?php if ($result['errors']): ?><div class="alert alert-warning small mb-0"><strong><?= count($result['errors']) ?> row(s) skipped:</strong><ul class="mb-0 ps-3"><?php foreach ($result['errors'] as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    </div></div>
    <?php endif; ?>
  </div>
  <div class="col-lg-6"><div class="card"><div class="card-header">Columns</div><div class="card-body small">
    <p>The first row must contain column headers. Only <code>title</code> is required; unknown columns are ignored.</p>
    <p class="font-monospace"><?= e(implode(', ', CatalogService::CSV_HEADERS)) ?></p>
    <ul class="mb-0">
      <li><code>authors</code>, <code>subjects</code>, <code>tags</code>: separate several values with semicolons.</li>
      <li><code>collection_type</code>: code or name (e.g. GEN, REF, FIL). Defaults to General.</li>
      <li><code>category</code>: created automatically if it does not exist.</li>
      <li><code>copies</code>: number of physical copies to create (barcodes generated automatically).</li>
      <li>Each row is imported in its own transaction — a bad row is reported and skipped without affecting the others. Duplicate ISBNs are rejected.</li>
    </ul>
  </div></div></div>
</div>
