<?php $this->layout('app', ['title' => 'My reservations', 'breadcrumbs' => ['Dashboard' => '/student', 'Reservations' => null]]); ?>
<div class="alert alert-light border small"><i class="bi bi-info-circle me-1"></i>Reserve a title when all copies are out. You join a first-come, first-served queue; when a copy is returned it is set aside for the next borrower and you have <?= (int) setting('hold_pickup_days', 3) ?> open day(s) to collect it.</div>
<div class="card">
  <?php if ($rows): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Title</th><th>Placed</th><th>Status</th><th>Queue / pickup</th><th class="text-end">Action</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="/catalog/<?= (int) $r['book_id'] ?>"><?= e($r['title']) ?></a><?php if ($r['location']): ?><div class="small text-muted">Pickup: <?= e($r['branch'] . ' — ' . $r['location']) ?></div><?php endif; ?></td>
        <td class="small"><?= e(fmt_datetime($r['queued_at'])) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="small">
          <?php if ($r['status'] === 'waiting'): ?>Position <strong>#<?= (int) $r['position'] ?></strong><?= $r['expected'] ? '<br><span class="text-muted">Expected around ' . e(fmt_date($r['expected'])) . '</span>' : '' ?>
          <?php elseif ($r['status'] === 'ready_for_pickup'): ?><span class="text-success fw-semibold">Ready! Collect by <?= e(fmt_date($r['pickup_expires_at'])) ?></span>
          <?php else: ?><?= e($r['close_reason'] ?: '—') ?><?php endif; ?>
        </td>
        <td class="text-end">
          <?php if (in_array($r['status'], ['waiting', 'ready_for_pickup'], true)): ?>
            <form method="post" action="/student/holds/<?= (int) $r['id'] ?>/cancel" data-confirm="Cancel your reservation for “<?= e($r['title']) ?>”? You will lose your place in the queue." data-confirm-class="btn-danger" data-confirm-text="Cancel reservation"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Cancel</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'hourglass', 'message' => 'You have no reservations.', 'hint' => 'Open a book whose copies are all borrowed and click “Reserve”.', 'action' => ['Browse the catalogue', '/catalog?availability=unavailable']]) ?><?php endif; ?>
</div>
