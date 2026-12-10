<?php $this->layout('app', ['title' => 'Reservations', 'breadcrumbs' => ['Dashboard' => '/admin', 'Reservations' => null]]); ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach (['active' => 'Active', 'ready_for_pickup' => 'On hold shelf', 'waiting' => 'Waiting', 'fulfilled' => 'Fulfilled', 'expired' => 'Expired', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $l): ?>
    <a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-light' ?>" href="/admin/holds?status=<?= $k ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Title</th><th>Borrower</th><th>Placed</th><th>Queue / shelf</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
    <?php foreach ($list->items as $h): ?>
      <tr>
        <td class="small"><a href="/admin/books/<?= (int) $h['book_id'] ?>"><?= e($h['title']) ?></a></td>
        <td class="small"><a href="/admin/students/<?= (int) $h['user_id'] ?>"><?= e($h['first_name'] . ' ' . $h['last_name']) ?></a> <span class="font-monospace text-muted"><?= e($h['student_no']) ?></span><?= $h['user_status'] !== 'active' ? ' ' . status_badge($h['user_status']) : '' ?></td>
        <td class="small"><?= e(fmt_datetime($h['queued_at'])) ?></td>
        <td class="small"><?php if ($h['status'] === 'waiting'): ?>#<?= (int) $h['position'] ?> in queue<?php elseif ($h['status'] === 'ready_for_pickup'): ?>Copy <span class="font-monospace"><?= e($h['barcode']) ?></span><br>collect by <?= e(fmt_date($h['pickup_expires_at'])) ?><?php else: ?><?= e($h['close_reason'] ?? '—') ?><?php endif; ?></td>
        <td><?= status_badge($h['status']) ?></td>
        <td class="text-end text-nowrap">
          <?php if ($h['status'] === 'ready_for_pickup'): ?><form class="d-inline" method="post" action="/admin/holds/<?= (int) $h['id'] ?>/checkout" data-confirm="Check out copy <?= e($h['barcode']) ?> to <?= e($h['first_name'] . ' ' . $h['last_name']) ?>?"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Check out</button></form><?php endif; ?>
          <?php if (in_array($h['status'], ['waiting', 'ready_for_pickup'], true)): ?><form class="d-inline" method="post" action="/admin/holds/<?= (int) $h['id'] ?>/cancel" data-confirm="Cancel this reservation? The student will be notified." data-reason="Reason" data-confirm-class="btn-danger" data-confirm-text="Cancel reservation"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Cancel</button></form><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'hourglass', 'message' => 'No reservations in this view.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
<p class="small text-muted mt-2">Queues are first-come, first-served. Returned copies are automatically captured for the next eligible borrower; unclaimed pickups expire and pass to the next in line.</p>
