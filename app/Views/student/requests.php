<?php $this->layout('app', ['title' => 'My borrowing requests', 'breadcrumbs' => ['Dashboard' => '/student', 'Requests' => null]]); ?>
<?php $this->start('actions'); ?><a class="btn btn-primary btn-sm" href="/catalog"><i class="bi bi-plus-lg me-1"></i>Request a book</a><?php $this->stop(); ?>
<div class="card">
  <?php if ($rows): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Title</th><th>Requested</th><th>Status</th><th>Details</th><th class="text-end">Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="/catalog/<?= (int) $r['book_id'] ?>"><?= e($r['title']) ?></a><?php if ($r['student_note']): ?><div class="small text-muted">Note: <?= e($r['student_note']) ?></div><?php endif; ?></td>
        <td class="small"><?= e(fmt_datetime($r['created_at'])) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="small">
          <?php if (in_array($r['status'], ['approved', 'ready_for_pickup'], true)): ?>Pick up by <strong><?= e(fmt_date($r['pickup_deadline'])) ?></strong><?= $r['barcode'] ? ' · copy ' . e($r['barcode']) : '' ?>
          <?php elseif ($r['status'] === 'rejected'): ?><span class="text-danger"><?= e($r['rejection_reason']) ?></span>
          <?php elseif ($r['status'] === 'pending'): ?>Awaiting librarian review
          <?php elseif ($r['status'] === 'expired'): ?>Not collected in time
          <?php else: ?>—<?php endif; ?>
        </td>
        <td class="text-end">
          <?php if (in_array($r['status'], ['pending', 'approved', 'ready_for_pickup'], true)): ?>
            <form method="post" action="/student/requests/<?= (int) $r['id'] ?>/cancel" data-confirm="Cancel your request for “<?= e($r['title']) ?>”?" data-confirm-class="btn-danger" data-confirm-text="Cancel request"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Cancel</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'inbox', 'message' => 'You have not requested any books yet.', 'action' => ['Browse the catalogue', '/catalog']]) ?><?php endif; ?>
</div>
