<?php $this->layout('app', ['title' => 'Books & copies', 'breadcrumbs' => ['Dashboard' => '/admin', 'Books' => null]]); $g = fn ($k) => $_GET[$k] ?? ''; ?>
<?php $this->start('actions'); ?>
  <a class="btn btn-primary btn-sm" href="/admin/books/new"><i class="bi bi-plus-lg me-1"></i>Add book</a>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/books/import"><i class="bi bi-upload me-1"></i>Import CSV</a>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/books/export<?= e(qs(['page' => null])) ?>"><i class="bi bi-download me-1"></i>Export</a>
<?php $this->stop(); ?>
<form class="card card-body mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label small" for="q">Search</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($g('q')) ?>" placeholder="Title, author, ISBN, barcode, subject" data-autocomplete></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="category">Category</label><select class="form-select form-select-sm" id="category" name="category" data-auto><option value="">All</option>
      <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $g('category') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="ctype">Collection</label><select class="form-select form-select-sm" id="ctype" name="ctype" data-auto><option value="">All</option>
      <?php foreach ($ctypes as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $g('ctype') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-4 col-md-1"><label class="form-label small" for="availability">Avail.</label><select class="form-select form-select-sm" id="availability" name="availability" data-auto>
      <?php foreach (['' => 'Any', 'available' => 'Yes', 'unavailable' => 'None'] as $k => $v): ?><option value="<?= $k ?>"<?= $g('availability') === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-4 col-md-1"><label class="form-label small" for="status">Status</label><select class="form-select form-select-sm" id="status" name="status" data-auto>
      <?php foreach (['' => 'All', 'active' => 'Active', 'archived' => 'Archived'] as $k => $v): ?><option value="<?= $k ?>"<?= $g('status') === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-4 col-md-1"><label class="form-label small" for="sort">Sort</label><select class="form-select form-select-sm" id="sort" name="sort" data-auto>
      <?php foreach (['' => 'Newest', 'title' => 'Title', 'year' => 'Year', 'popular' => 'Popular'] as $k => $v): ?><option value="<?= $k ?>"<?= $g('sort') === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Go</button></div>
  </div>
</form>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th style="width:48px"></th><th>Title</th><th>ISBN / call no.</th><th>Category</th><th class="text-center">Copies</th><th class="text-center">Available</th><th class="text-center">Loans</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($list->items as $b): ?>
      <tr>
        <td><img src="<?= e(cover_url($b['cover_path'])) ?>" alt="" width="36" height="52" class="rounded object-fit-cover"></td>
        <td><a class="fw-semibold" href="/admin/books/<?= (int) $b['id'] ?>"><?= e($b['title']) ?></a><div class="small text-muted"><?= e($b['authors'] ?? '') ?><?= $b['publication_year'] ? ' · ' . (int) $b['publication_year'] : '' ?></div></td>
        <td class="small font-monospace"><?= e($b['isbn'] ?? '—') ?><div class="text-muted"><?= e($b['call_number'] ?? '') ?></div></td>
        <td class="small"><?= e($b['category'] ?? '—') ?><div class="text-muted"><?= e($b['collection_type']) ?></div></td>
        <td class="text-center"><?= (int) $b['total_copies'] ?></td>
        <td class="text-center"><span class="badge <?= (int) $b['available_copies'] > 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int) $b['available_copies'] ?></span></td>
        <td class="text-center"><?= (int) $b['loan_count'] ?></td>
        <td><?= status_badge($b['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'book', 'message' => 'No books match your search.', 'action' => ['Add a book', '/admin/books/new']]) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
