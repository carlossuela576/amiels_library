<?php $this->layout('public', ['title' => 'Home']); ?>
<section class="hero">
  <div class="container position-relative" style="z-index:1">
    <div class="small text-uppercase fw-semibold text-gold mb-2" style="letter-spacing:.12em"><?= e(setting('institution_name')) ?></div>
    <h1 class="mb-3">Find, borrow and reserve books<br class="d-none d-md-block"> from <?= e(setting('library_name')) ?></h1>
    <p class="lead opacity-75 mb-4">Search <?= number_format($stats['titles']) ?> titles · <?= number_format($stats['available']) ?> copies on the shelf right now</p>
    <form class="search-big" action="/catalog" method="get" role="search">
      <div class="input-group input-group-lg shadow">
        <input class="form-control" name="q" placeholder="Title, author, ISBN or subject…" data-autocomplete aria-label="Search the catalogue">
        <button class="btn btn-accent px-4" type="submit"><i class="bi bi-search me-1"></i> Search</button>
      </div>
    </form>
    <div class="mt-3 d-flex flex-wrap gap-2">
      <?php foreach (array_slice($categories, 0, 6) as $c): ?>
        <a class="badge rounded-pill bg-light bg-opacity-10 border border-light border-opacity-25 text-white fw-normal px-3 py-2" href="/catalog?category=<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<div class="container mt-5">
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="d-flex justify-content-between align-items-end mb-3"><h2 class="section-title mb-0">Recently added</h2><a href="/catalog?sort=new" class="small">See all &rarr;</a></div>
      <div class="row row-cols-2 row-cols-sm-3 row-cols-md-6 row-cols-lg-3 row-cols-xl-6 g-3">
        <?php foreach ($newBooks as $b): ?><div class="col"><?= $this->partial('book_card', ['b' => $b]) ?></div><?php endforeach; ?>
      </div>
      <?php if ($popular): ?>
      <div class="d-flex justify-content-between align-items-end mb-3 mt-5"><h2 class="section-title mb-0">Most borrowed</h2><a href="/catalog?sort=popular" class="small">See all &rarr;</a></div>
      <div class="row row-cols-2 row-cols-sm-3 row-cols-md-6 row-cols-lg-3 row-cols-xl-6 g-3">
        <?php foreach ($popular as $b): ?><div class="col"><?= $this->partial('book_card', ['b' => $b]) ?></div><?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <div class="col-lg-4">
      <div class="card mb-4">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-megaphone me-2 text-gold"></i>Announcements</span><a class="small fw-normal" href="/news">All</a></div>
        <div class="list-group list-group-flush">
          <?php foreach ($announcements as $a): ?>
            <div class="list-group-item">
              <div class="d-flex gap-2 align-items-center"><?php if ($a['is_pinned']): ?><i class="bi bi-pin-angle-fill text-gold"></i><?php endif; ?><strong class="small"><?= e($a['title']) ?></strong></div>
              <div class="small text-muted mt-1"><?= nl2br(e(mb_strimwidth($a['body'], 0, 220, '…'))) ?></div>
              <div class="text-muted mt-1" style="font-size:.72rem"><?= fmt_date($a['publish_at'] ?? $a['created_at']) ?></div>
            </div>
          <?php endforeach; ?>
          <?php if (!$announcements): ?><div class="list-group-item small text-muted">No announcements right now.</div><?php endif; ?>
        </div>
      </div>
      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-clock me-2 text-gold"></i>Library hours</div>
        <div class="card-body small"><?= nl2br(e(setting('operating_hours'))) ?></div>
      </div>
      <div class="card">
        <div class="card-header"><i class="bi bi-stars me-2 text-gold"></i>What you can do online</div>
        <ul class="list-group list-group-flush small">
          <li class="list-group-item"><i class="bi bi-inbox me-2"></i>Request books on the shelf</li>
          <li class="list-group-item"><i class="bi bi-hourglass-split me-2"></i>Reserve books that are out</li>
          <li class="list-group-item"><i class="bi bi-arrow-repeat me-2"></i>Renew your loans</li>
          <li class="list-group-item"><i class="bi bi-calendar-check me-2"></i>Book study rooms and consultations</li>
          <li class="list-group-item"><i class="bi bi-cash-coin me-2"></i>Track fines and payments</li>
        </ul>
      </div>
    </div>
  </div>
</div>
