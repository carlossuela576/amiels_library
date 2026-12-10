<a class="card book-card text-dark" href="/catalog/<?= (int) $b['id'] ?>">
  <img class="book-cover" src="<?= e(cover_url($b['cover_path'] ?? null)) ?>" alt="Cover of <?= e($b['title']) ?>" loading="lazy">
  <div class="card-body p-2">
    <div class="book-title-sm"><?= e($b['title']) ?></div>
    <?php if (!empty($b['authors'])): ?><div class="small text-muted text-truncate"><?= e($b['authors']) ?></div><?php endif; ?>
    <?php if (isset($b['available_copies'])): ?>
      <div class="mt-1"><?= (int) $b['available_copies'] > 0
          ? '<span class="badge text-bg-success badge-status">Available</span>'
          : '<span class="badge text-bg-secondary badge-status">All copies out</span>' ?></div>
    <?php endif; ?>
  </div>
</a>
