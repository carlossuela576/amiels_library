<?php $this->layout('public', ['title' => 'Catalogue']); ?>
<div class="bg-white border-bottom">
  <div class="container py-4">
    <h1 class="h3 serif mb-3">Library catalogue</h1>
    <form class="filters" method="get" action="/catalog" role="search">
      <div class="row g-2">
        <div class="col-lg-5"><input class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="Title, author, ISBN, subject, tag or barcode" data-autocomplete aria-label="Search"></div>
        <div class="col-6 col-lg-2"><select class="form-select" name="category" data-auto aria-label="Category"><option value="">All categories</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $f['category'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-lg-2"><select class="form-select" name="availability" data-auto aria-label="Availability">
          <option value="">Any availability</option><option value="available"<?= $f['availability'] === 'available' ? ' selected' : '' ?>>Available now</option>
          <option value="unavailable"<?= $f['availability'] === 'unavailable' ? ' selected' : '' ?>>All copies out</option></select></div>
        <div class="col-6 col-lg-2"><select class="form-select" name="sort" data-auto aria-label="Sort">
          <option value="">Newest first</option><option value="title"<?= $f['sort'] === 'title' ? ' selected' : '' ?>>Title A–Z</option>
          <option value="year"<?= $f['sort'] === 'year' ? ' selected' : '' ?>>Publication year</option><option value="popular"<?= $f['sort'] === 'popular' ? ' selected' : '' ?>>Most borrowed</option></select></div>
        <div class="col-6 col-lg-1 d-grid"><button class="btn btn-primary"><i class="bi bi-search"></i><span class="d-lg-none ms-1">Search</span></button></div>
      </div>
      <details class="mt-2"<?= ($f['ctype'] || $f['language'] || $f['year_from'] || $f['year_to']) ? ' open' : '' ?>>
        <summary class="small text-muted">Advanced filters</summary>
        <div class="row g-2 mt-1">
          <div class="col-md-3"><select class="form-select form-select-sm" name="ctype" aria-label="Collection"><option value="">Any collection</option>
            <?php foreach ($ctypes as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $f['ctype'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-3"><select class="form-select form-select-sm" name="language" aria-label="Language"><option value="">Any language</option>
            <?php foreach ($languages as $l): ?><option<?= $f['language'] === $l ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-2"><input class="form-control form-control-sm" type="number" name="year_from" value="<?= e($f['year_from']) ?>" placeholder="Year from" aria-label="Year from"></div>
          <div class="col-md-2"><input class="form-control form-control-sm" type="number" name="year_to" value="<?= e($f['year_to']) ?>" placeholder="Year to" aria-label="Year to"></div>
          <div class="col-md-2"><a class="btn btn-sm btn-light w-100" href="/catalog">Clear filters</a></div>
        </div>
      </details>
    </form>
  </div>
</div>
<div class="container mt-4">
  <?php if ($page->total === 0): ?>
    <?= $this->partial('empty', ['icon' => 'search', 'message' => 'No books match your search.', 'hint' => 'Try fewer words, check the spelling, or clear the filters.', 'action' => ['Clear filters', '/catalog']]) ?>
  <?php else: ?>
  <div class="list-group">
    <?php foreach ($page->items as $b): ?>
      <a class="list-group-item list-group-item-action p-3" href="/catalog/<?= (int) $b['id'] ?>">
        <div class="d-flex gap-3">
          <img src="<?= e(cover_url($b['cover_path'])) ?>" alt="" width="64" height="94" style="object-fit:cover;border-radius:.35rem" loading="lazy">
          <div class="min-w-0 flex-grow-1">
            <div class="fw-semibold text-dark"><?= e($b['title']) ?><?= $b['subtitle'] ? '<span class="fw-normal text-muted">: ' . e($b['subtitle']) . '</span>' : '' ?></div>
            <div class="small text-muted"><?= e($b['authors'] ?: 'Unknown author') ?><?= $b['publication_year'] ? ' · ' . (int) $b['publication_year'] : '' ?><?= $b['publisher'] ? ' · ' . e($b['publisher']) : '' ?></div>
            <div class="small mt-1 d-flex flex-wrap gap-2 align-items-center">
              <?php if ($b['category']): ?><span class="badge text-bg-light border"><?= e($b['category']) ?></span><?php endif; ?>
              <span class="badge text-bg-light border"><?= e($b['collection_type']) ?></span>
              <?php if (!(int) $b['is_loanable']): ?><span class="badge text-bg-info text-dark badge-status">In-library use</span>
              <?php elseif ((int) $b['available_copies'] > 0): ?><span class="badge text-bg-success badge-status"><?= (int) $b['available_copies'] ?> of <?= (int) $b['total_copies'] ?> available</span>
              <?php else: ?><span class="badge text-bg-secondary badge-status">All <?= (int) $b['total_copies'] ?> copies out · reserve</span><?php endif; ?>
              <?php if ($b['isbn']): ?><span class="text-muted">ISBN <?= e($b['isbn']) ?></span><?php endif; ?>
            </div>
          </div>
          <i class="bi bi-chevron-right text-muted align-self-center"></i>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
  <?= $this->partial('pagination', ['p' => $page]) ?>
  <?php endif; ?>
</div>
