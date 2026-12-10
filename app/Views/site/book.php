<?php
$this->layout('public', ['title' => $book['title']]);
$u = auth_user();
$isStudent = $u && $u['role'] === 'student';
$loanable = (int) $book['is_loanable'] === 1;
?>
<div class="container mt-4">
  <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="/catalog">Catalogue</a></li><li class="breadcrumb-item active"><?= e(mb_strimwidth($book['title'], 0, 60, '…')) ?></li></ol></nav>
  <div class="row g-4">
    <div class="col-md-4 col-lg-3 text-center text-md-start">
      <img class="book-cover-lg" src="<?= e(cover_url($book['cover_path'])) ?>" alt="Cover of <?= e($book['title']) ?>">
    </div>
    <div class="col-md-8 col-lg-6">
      <?php if ($book['status'] === 'archived'): ?><div class="alert alert-secondary py-2">This title is archived (visible to staff only).</div><?php endif; ?>
      <h1 class="h2 serif mb-1"><?= e($book['title']) ?></h1>
      <?php if ($book['subtitle']): ?><div class="fs-5 text-muted mb-2"><?= e($book['subtitle']) ?></div><?php endif; ?>
      <div class="mb-3">by <strong><?= e($authors ?: 'Unknown author') ?></strong></div>
      <?php if ($book['description']): ?><p class="text-body-secondary"><?= nl2br(e($book['description'])) ?></p><?php endif; ?>
      <dl class="row small mb-0">
        <?php foreach ([
            'ISBN' => $book['isbn'], 'Publisher' => $book['publisher'], 'Year' => $book['publication_year'], 'Edition' => $book['edition'],
            'Pages' => $book['pages'], 'Language' => $book['language'], 'Category' => $book['category'], 'Collection' => $book['collection_type'],
            'Call number' => $book['call_number'], 'Subjects' => $subjects, 'Tags' => $tags,
        ] as $k => $v): if ($v === null || $v === '') { continue; } ?>
          <dt class="col-sm-3 text-muted fw-normal"><?= e($k) ?></dt><dd class="col-sm-9"><?= e($v) ?></dd>
        <?php endforeach; ?>
      </dl>
    </div>
    <div class="col-lg-3">
      <div class="card">
        <div class="card-body">
          <div class="d-flex align-items-center gap-2 mb-2">
            <?php if (!$loanable): ?><span class="badge text-bg-info text-dark">In-library use only</span>
            <?php elseif ($available > 0): ?><span class="badge text-bg-success"><?= $available ?> available</span>
            <?php else: ?><span class="badge text-bg-secondary">All copies out</span><?php endif; ?>
            <?php if ($waiting): ?><span class="badge text-bg-warning text-dark"><?= $waiting ?> waiting</span><?php endif; ?>
          </div>
          <?php if ($loanable): ?><div class="small text-muted mb-3">Loan period: <?= (int) $rule['loan_days'] ?> days · Renewals: <?= (int) $rule['max_renewals'] ?><?= $available === 0 && $nextDue ? '<br>Next copy due back: ' . e(fmt_date($nextDue)) : '' ?></div><?php endif; ?>

          <?php if (!$u): ?>
            <a class="btn btn-primary w-100" href="/login">Sign in to borrow or reserve</a>
          <?php elseif (!$isStudent): ?>
            <a class="btn btn-outline-primary w-100" href="/admin/books/<?= (int) $book['id'] ?>"><i class="bi bi-pencil me-1"></i>Manage in admin</a>
          <?php elseif (!$loanable): ?>
            <div class="small text-muted">Ask at the desk to use this item inside the library.</div>
          <?php elseif ($state['loan']): ?>
            <div class="alert alert-success small mb-0">You have this book. Due <?= e(fmt_date($state['loan']['due_at'])) ?>. <a href="/student/loans">My loans</a></div>
          <?php elseif ($state['request']): ?>
            <div class="alert alert-info small mb-0">Your request is <strong><?= e(label($state['request']['status'])) ?></strong>. <a href="/student/requests">View</a></div>
          <?php elseif ($state['hold']): ?>
            <div class="alert alert-info small mb-0">You reserved this title<?= $state['position'] ? ' — position <strong>#' . (int) $state['position'] . '</strong> in queue' : '' ?>. <a href="/student/holds">View</a></div>
          <?php elseif ($state['blockers']): ?>
            <div class="alert alert-warning small mb-0"><strong>You can't borrow right now:</strong><ul class="mb-0 ps-3"><?php foreach ($state['blockers'] as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul></div>
          <?php elseif ($available > 0): ?>
            <form method="post" action="/student/requests">
              <?= csrf_field() ?><input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>">
              <label class="form-label small" for="note">Note to librarian (optional)</label>
              <input class="form-control form-control-sm mb-2" id="note" name="note" maxlength="255">
              <button class="btn btn-primary w-100"><i class="bi bi-inbox me-1"></i>Request to borrow</button>
              <div class="form-text">A librarian will approve your request and notify you when it is ready for pickup.</div>
            </form>
          <?php elseif ((int) $book['holds_allowed'] === 1): ?>
            <form method="post" action="/student/holds">
              <?= csrf_field() ?><input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>">
              <?php if (count($pickupLocations) > 1): ?>
                <label class="form-label small" for="pickup">Pickup location</label>
                <select class="form-select form-select-sm mb-2" name="pickup_location_id" id="pickup">
                  <?php foreach ($pickupLocations as $l): ?><option value="<?= (int) $l['id'] ?>"><?= e($l['branch'] . ' — ' . $l['name']) ?></option><?php endforeach; ?>
                </select>
              <?php endif; ?>
              <button class="btn btn-accent w-100"><i class="bi bi-hourglass-split me-1"></i>Reserve (join queue)</button>
              <div class="form-text">You will be #<?= $waiting + 1 ?> in the queue. We'll notify you when a copy is set aside for you.</div>
            </form>
          <?php else: ?>
            <div class="small text-muted">Reservations are not available for this title.</div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="card mt-4">
    <div class="card-header">Copies (<?= count($copies) ?>)</div>
    <div class="table-responsive">
      <table class="table table-sm mb-0 align-middle">
        <thead><tr><th>Copy</th><th>Location</th><th>Shelf</th><th>Status</th><th>Due back</th></tr></thead>
        <tbody>
          <?php foreach ($copies as $c): ?>
            <tr><td class="font-monospace small"><?= e($c['barcode']) ?></td><td><?= e(trim(($c['branch'] ?? '') . ' — ' . ($c['location'] ?? ''), ' —')) ?></td><td><?= e($c['shelf']) ?></td>
              <td><?= status_badge(in_array($c['status'], ['requested', 'reserved', 'on_hold'], true) ? 'on_hold' : $c['status']) ?></td><td class="small"><?= $c['due_at'] ? e(fmt_date($c['due_at'])) : '—' ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$copies): ?><tr><td colspan="5" class="text-muted small text-center py-3">No circulating copies.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($related): ?>
  <h2 class="section-title mt-5 mb-3">Readers also borrowed</h2>
  <div class="row row-cols-2 row-cols-sm-3 row-cols-md-6 g-3">
    <?php foreach ($related as $b): ?><div class="col"><?= $this->partial('book_card', ['b' => $b]) ?></div><?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
