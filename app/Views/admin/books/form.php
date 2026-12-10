<?php
$isNew = $b === null;
$b ??= [];
$v = fn (string $k, $d = '') => old($k, $b[$k] ?? $d);
$this->layout('app', ['title' => $isNew ? 'Add book' : 'Edit book',
    'breadcrumbs' => ['Dashboard' => '/admin', 'Books' => '/admin/books'] + ($isNew ? ['Add' => null] : [$b['title'] => '/admin/books/' . $b['id'], 'Edit' => null])]);
?>
<form method="post" action="<?= $isNew ? '/admin/books' : '/admin/books/' . (int) $b['id'] ?>" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card mb-4"><div class="card-header">Bibliographic details</div><div class="card-body row g-3">
        <div class="col-md-8"><label class="form-label" for="title">Title *</label><input class="form-control<?= is_invalid('title') ?>" id="title" name="title" value="<?= $v('title') ?>" required maxlength="255"><?= field_error('title') ?></div>
        <div class="col-md-4"><label class="form-label" for="isbn">ISBN</label><input class="form-control<?= is_invalid('isbn') ?>" id="isbn" name="isbn" value="<?= $v('isbn') ?>" maxlength="20" placeholder="10 or 13 digits"><?= field_error('isbn') ?></div>
        <div class="col-12"><label class="form-label" for="subtitle">Subtitle</label><input class="form-control" id="subtitle" name="subtitle" value="<?= $v('subtitle') ?>" maxlength="255"></div>
        <div class="col-md-8"><label class="form-label" for="authors">Author(s) *</label><input class="form-control<?= is_invalid('authors') ?>" id="authors" name="authors" value="<?= $v('authors') ?>" required placeholder="Separate several authors with semicolons"><?= field_error('authors') ?></div>
        <div class="col-md-4"><label class="form-label" for="publisher">Publisher</label><input class="form-control" id="publisher" name="publisher" value="<?= $v('publisher') ?>" maxlength="150"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="publication_year">Year</label><input type="number" class="form-control<?= is_invalid('publication_year') ?>" id="publication_year" name="publication_year" value="<?= $v('publication_year') ?>" min="1000" max="<?= (int) date('Y') + 1 ?>"><?= field_error('publication_year') ?></div>
        <div class="col-6 col-md-3"><label class="form-label" for="edition">Edition</label><input class="form-control" id="edition" name="edition" value="<?= $v('edition') ?>" maxlength="50"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="pages">Pages</label><input type="number" class="form-control<?= is_invalid('pages') ?>" id="pages" name="pages" value="<?= $v('pages') ?>" min="1"><?= field_error('pages') ?></div>
        <div class="col-6 col-md-3"><label class="form-label" for="language">Language</label><input class="form-control" id="language" name="language" value="<?= $v('language', 'English') ?>" maxlength="40"></div>
        <div class="col-md-4"><label class="form-label" for="category_id">Category</label><select class="form-select" id="category_id" name="category_id"><option value="">—</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $v('category_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label" for="collection_type_id">Collection type *</label><select class="form-select<?= is_invalid('collection_type_id') ?>" id="collection_type_id" name="collection_type_id" required>
          <?php foreach ($ctypes as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $v('collection_type_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?><?= (int) $c['is_loanable'] ? '' : ' (in-library use)' ?></option><?php endforeach; ?></select><?= field_error('collection_type_id') ?></div>
        <div class="col-md-4"><label class="form-label" for="call_number">Call number</label><input class="form-control" id="call_number" name="call_number" value="<?= $v('call_number') ?>" maxlength="60"></div>
        <div class="col-md-6"><label class="form-label" for="subjects">Subjects</label><input class="form-control" id="subjects" name="subjects" value="<?= $v('subjects') ?>" placeholder="Semicolon-separated"></div>
        <div class="col-md-6"><label class="form-label" for="tags">Tags / keywords</label><input class="form-control" id="tags" name="tags" value="<?= $v('tags') ?>" placeholder="Semicolon-separated"></div>
        <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="4" maxlength="5000"><?= $v('description') ?></textarea></div>
      </div></div>
    </div>
    <div class="col-lg-4">
      <div class="card mb-4"><div class="card-header">Cover</div><div class="card-body text-center">
        <img src="<?= e(cover_url($b['cover_path'] ?? null)) ?>" alt="" class="rounded mb-3" style="max-height:200px">
        <input type="file" class="form-control form-control-sm" name="cover" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Cover image">
        <div class="form-text">JPG, PNG, WEBP or GIF, max 2 MB. Images are re-encoded for safety.</div>
      </div></div>
      <div class="card mb-4"><div class="card-header">Circulation</div><div class="card-body">
        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" id="holds_allowed" name="holds_allowed" value="1"<?= (int) $v('holds_allowed', 1) ? ' checked' : '' ?>><label class="form-check-label" for="holds_allowed">Allow reservations</label></div>
        <label class="form-label" for="acquisition_source">Acquisition source</label><select class="form-select" id="acquisition_source" name="acquisition_source">
          <?php foreach (['' => '—', 'purchase' => 'Purchase', 'donation' => 'Donation', 'exchange' => 'Exchange', 'import' => 'Import', 'other' => 'Other'] as $k => $l): ?><option value="<?= $k ?>"<?= (string) $v('acquisition_source') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      </div></div>
      <?php if ($isNew): ?>
      <div class="card mb-4"><div class="card-header">Initial copies</div><div class="card-body row g-2">
        <div class="col-6"><label class="form-label small" for="copies">Number of copies</label><input type="number" class="form-control" id="copies" name="copies" value="<?= old('copies', '1') ?>" min="0" max="200"></div>
        <div class="col-6"><label class="form-label small" for="acquisition_cost">Unit cost (₱)</label><input class="form-control" id="acquisition_cost" name="acquisition_cost" value="<?= old('acquisition_cost') ?>" inputmode="decimal"></div>
        <div class="col-7"><label class="form-label small" for="location_id">Location</label><select class="form-select" id="location_id" name="location_id"><option value="">—</option>
          <?php foreach ($locations as $l): ?><option value="<?= (int) $l['id'] ?>"><?= e($l['branch'] . ' — ' . $l['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-5"><label class="form-label small" for="shelf">Shelf</label><input class="form-control" id="shelf" name="shelf" maxlength="60"></div>
        <div class="col-12 form-text">Accession numbers and barcodes are generated automatically.</div>
      </div></div>
      <?php endif; ?>
      <div class="d-grid gap-2"><button class="btn btn-primary"><?= $isNew ? 'Add book' : 'Save changes' ?></button><a class="btn btn-light" href="<?= $isNew ? '/admin/books' : '/admin/books/' . (int) $b['id'] ?>">Cancel</a></div>
    </div>
  </div>
</form>
