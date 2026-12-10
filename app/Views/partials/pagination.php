<?php /** @var \App\Core\Paginator $p */ if ($p->total === 0) { return; } ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 small">
  <div class="text-muted">Showing <?= $p->from() ?>–<?= $p->to() ?> of <?= number_format($p->total) ?></div>
  <?php if ($p->lastPage() > 1): ?>
  <nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0">
    <li class="page-item<?= $p->page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="<?= e(qs(['page' => $p->page - 1])) ?>">&laquo;</a></li>
    <?php for ($i = max(1, $p->page - 2); $i <= min($p->lastPage(), $p->page + 2); $i++): ?>
      <li class="page-item<?= $i === $p->page ? ' active' : '' ?>"><a class="page-link" href="<?= e(qs(['page' => $i])) ?>"><?= $i ?></a></li>
    <?php endfor; ?>
    <li class="page-item<?= $p->page >= $p->lastPage() ? ' disabled' : '' ?>"><a class="page-link" href="<?= e(qs(['page' => $p->page + 1])) ?>">&raquo;</a></li>
  </ul></nav>
  <?php endif; ?>
</div>
