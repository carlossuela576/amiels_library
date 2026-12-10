<?php $this->layout('app', ['title' => 'Borrowing requests', 'breadcrumbs' => ['Dashboard' => '/admin', 'Requests' => null]]); ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
  <?php foreach (['open' => 'Open', 'pending' => 'Pending', 'approved' => 'Approved / ready', 'checked_out' => 'Checked out', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'expired' => 'Expired', 'all' => 'All'] as $k => $l): ?>
    <a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-light' ?>" href="/admin/requests?status=<?= $k ?>"><?= $l ?></a>
  <?php endforeach; ?>
  <form class="ms-auto d-flex gap-2" method="get"><input type="hidden" name="status" value="<?= e($status) ?>"><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Title, student ID or name" aria-label="Search"><button class="btn btn-sm btn-primary">Search</button></form>
</div>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Requested</th><th>Student</th><th>Title</th><th>Status</th><th style="min-width:330px">Action</th></tr></thead><tbody>
    <?php foreach ($list->items as $r): ?>
      <tr>
        <td class="small text-nowrap"><?= e(fmt_datetime($r['created_at'])) ?><div class="text-muted"><?= e(time_ago($r['created_at'])) ?></div></td>
        <td class="small"><a href="/admin/students/<?= (int) $r['user_id'] ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><div class="font-monospace text-muted"><?= e($r['student_no']) ?></div></td>
        <td class="small"><a href="/admin/books/<?= (int) $r['book_id'] ?>"><?= e($r['title']) ?></a><?= $r['student_note'] ? '<div class="text-muted">“' . e($r['student_note']) . '”</div>' : '' ?>
          <?php if ($r['status'] === 'pending'): ?><div class="<?= (int) $r['available'] ? 'text-success' : 'text-danger' ?>"><?= (int) $r['available'] ?> available</div><?php endif; ?></td>
        <td><?= status_badge($r['status']) ?>
          <?php if ($r['barcode']): ?><div class="small font-monospace text-muted"><?= e($r['barcode']) ?></div><?php endif; ?>
          <?php if ($r['pickup_deadline'] && in_array($r['status'], ['approved', 'ready_for_pickup'], true)): ?><div class="small text-muted">until <?= e(fmt_date($r['pickup_deadline'])) ?></div><?php endif; ?>
          <?php if ($r['rejection_reason']): ?><div class="small text-muted"><?= e($r['rejection_reason']) ?></div><?php endif; ?></td>
        <td>
          <?php if ($r['status'] === 'pending'): ?>
            <?php if ($r['blockers']): ?><div class="small text-danger mb-1"><i class="bi bi-exclamation-triangle me-1"></i><?= e(implode(' ', $r['blockers'])) ?></div><?php endif; ?>
            <div class="d-flex flex-wrap gap-1">
              <?php if ($r['copies']): ?>
              <form method="post" action="/admin/requests/<?= (int) $r['id'] ?>/approve" class="d-flex gap-1"><?= csrf_field() ?>
                <select class="form-select form-select-sm" name="copy_id" aria-label="Copy to allocate" style="width:auto"><option value="">Any copy</option><?php foreach ($r['copies'] as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['barcode']) ?></option><?php endforeach; ?></select>
                <button class="btn btn-sm btn-success">Approve</button></form>
              <?php else: ?><span class="small text-muted align-self-center">No copy available —</span><?php endif; ?>
              <form method="post" action="/admin/requests/<?= (int) $r['id'] ?>/reject" data-confirm="Reject this request?" data-reason="Reason shown to the student" data-confirm-class="btn-danger" data-confirm-text="Reject"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Reject</button></form>
            </div>
          <?php elseif ($r['status'] === 'approved'): ?>
            <div class="d-flex gap-1">
              <form method="post" action="/admin/requests/<?= (int) $r['id'] ?>/ready"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">Mark ready for pickup</button></form>
              <form method="post" action="/admin/requests/<?= (int) $r['id'] ?>/checkout" data-confirm="Check out copy <?= e($r['barcode']) ?> to <?= e($r['first_name'] . ' ' . $r['last_name']) ?> now?"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Check out</button></form>
            </div>
          <?php elseif ($r['status'] === 'ready_for_pickup'): ?>
            <form method="post" action="/admin/requests/<?= (int) $r['id'] ?>/checkout" data-confirm="Check out copy <?= e($r['barcode']) ?> to <?= e($r['first_name'] . ' ' . $r['last_name']) ?> now?"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Check out</button></form>
          <?php elseif ($r['loan_id']): ?><a class="small" href="/admin/loans/<?= (int) $r['loan_id'] ?>/receipt" target="_blank">Loan #<?= (int) $r['loan_id'] ?></a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'inbox', 'message' => 'No requests in this view.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
<p class="small text-muted mt-2">Approving sets a specific copy aside (status “requested”) and starts the pickup window. The book is only checked out when the student collects it at the desk.</p>
