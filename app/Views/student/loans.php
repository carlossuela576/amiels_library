<?php $this->layout('app', ['title' => 'My borrowed books', 'breadcrumbs' => ['Dashboard' => '/student', 'Borrowed books' => null]]); $now = time(); ?>
<?php $this->start('actions'); ?><a class="btn btn-outline-primary btn-sm" href="/student/records.pdf" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Download records</a><?php $this->stop(); ?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link<?= $tab === 'current' ? ' active' : '' ?>" href="/student/loans">Current (<?= count($current) ?>)</a></li>
  <li class="nav-item"><a class="nav-link<?= $tab === 'history' ? ' active' : '' ?>" href="/student/loans?tab=history">History (<?= $history->total ?>)</a></li>
</ul>
<?php if ($tab === 'current'): ?>
<div class="card">
  <?php if ($current): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Title</th><th>Borrowed</th><th>Due date</th><th>Renewals</th><th>Status</th><th class="text-end">Renew</th></tr></thead><tbody>
    <?php foreach ($current as $l): $over = strtotime($l['due_at']) < $now; $days = (int) floor((strtotime($l['due_at']) - $now) / 86400); ?>
      <tr>
        <td><a href="/catalog/<?= (int) $l['book_id'] ?>"><?= e($l['title']) ?></a><div class="small text-muted font-monospace"><?= e($l['barcode']) ?></div></td>
        <td class="small"><?= e(fmt_date($l['checked_out_at'])) ?></td>
        <td class="<?= $over ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_date($l['due_at'])) ?><div class="small <?= $over ? 'text-danger' : 'text-muted' ?>"><?= $over ? abs($days) . ' day(s) overdue' : ($days === 0 ? 'Due today' : "in $days day(s)") ?></div></td>
        <td><?= (int) $l['renewal_count'] ?> / <?= (int) $l['max_renewals'] ?></td>
        <td><?= status_badge($over ? 'overdue' : 'borrowed') ?></td>
        <td class="text-end">
          <?php if (!$l['renew_blockers']): ?>
            <form method="post" action="/student/loans/<?= (int) $l['id'] ?>/renew" data-confirm="Renew “<?= e($l['title']) ?>” for <?= (int) $l['renewal_days'] ?> more days?"><?= csrf_field() ?><button class="btn btn-sm btn-primary"><i class="bi bi-arrow-repeat me-1"></i>Renew</button></form>
          <?php else: ?>
            <span class="small text-muted" title="<?= e(implode(' ', $l['renew_blockers'])) ?>"><i class="bi bi-info-circle"></i> <?= e($l['renew_blockers'][0]) ?></span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'journal', 'message' => 'You have no books on loan.', 'action' => ['Find a book', '/catalog']]) ?><?php endif; ?>
</div>
<p class="small text-muted mt-2">Return books to the circulation desk. Overdue items accrue fines daily after the grace period; closed days are not charged.</p>
<?php else: ?>
<div class="card">
  <?php if ($history->items): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Title</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Days late</th><th>Outcome</th></tr></thead><tbody>
    <?php foreach ($history->items as $l): ?>
      <tr><td><a href="/catalog/<?= (int) $l['book_id'] ?>"><?= e($l['title']) ?></a></td><td class="small"><?= e(fmt_date($l['checked_out_at'])) ?></td><td class="small"><?= e(fmt_date($l['due_at'])) ?></td>
        <td class="small"><?= e(fmt_date($l['returned_at'])) ?></td><td><?= (int) $l['days_late'] ?></td><td><?= status_badge($l['status'] === 'lost' ? 'lost' : ($l['outcome'] ?: 'returned')) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'clock-history', 'message' => 'No borrowing history yet.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $history]) ?>
<?php endif; ?>
