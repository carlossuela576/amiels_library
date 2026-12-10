<?php $this->layout('app', ['title' => 'Loans', 'breadcrumbs' => ['Dashboard' => '/admin', 'Loans' => null]]); $now = time(); $back = '/admin/loans' . qs([]); ?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
  <?php foreach (['open' => 'On loan', 'overdue' => 'Overdue', 'due_soon' => 'Due soon', 'returned' => 'Returned', 'lost' => 'Lost', 'all' => 'All'] as $k => $l): ?>
    <a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-light' ?>" href="/admin/loans?status=<?= $k ?>"><?= $l ?></a>
  <?php endforeach; ?>
  <form class="ms-auto d-flex gap-2" method="get"><input type="hidden" name="status" value="<?= e($status) ?>"><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Title, barcode, student" aria-label="Search"><button class="btn btn-sm btn-primary">Search</button></form>
</div>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Borrower</th><th>Title</th><th>Out</th><th>Due</th><th>Ren.</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
    <?php foreach ($list->items as $l): $open = !$l['returned_at'] && in_array($l['status'], ['borrowed', 'overdue'], true); $over = $open && strtotime($l['due_at']) < $now; ?>
      <tr>
        <td class="small"><a href="/admin/students/<?= (int) $l['user_id'] ?>"><?= e($l['first_name'] . ' ' . $l['last_name']) ?></a><div class="font-monospace text-muted"><?= e($l['student_no']) ?></div></td>
        <td class="small"><?= e($l['title']) ?><div class="font-monospace text-muted"><?= e($l['barcode']) ?></div></td>
        <td class="small"><?= e(fmt_date($l['checked_out_at'])) ?></td>
        <td class="small<?= $over ? ' text-danger fw-semibold' : '' ?>"><?= e(fmt_date($l['due_at'])) ?><?= $l['returned_at'] ? '<div class="text-muted">ret. ' . e(fmt_date($l['returned_at'])) . '</div>' : '' ?><?= $l['overdue_fine'] ? '<div class="text-danger">fine ' . e(money($l['overdue_fine'])) . '</div>' : '' ?></td>
        <td class="small"><?= (int) $l['renewal_count'] ?>/<?= (int) $l['max_renewals'] ?></td>
        <td><?= status_badge($over ? 'overdue' : $l['status']) ?></td>
        <td class="text-end text-nowrap">
          <?php if ($open): ?>
            <a class="btn btn-sm btn-light" href="/admin/returns?barcode=<?= e(urlencode($l['barcode'])) ?>">Return</a>
            <div class="btn-group">
              <form method="post" action="/admin/loans/<?= (int) $l['id'] ?>/renew"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn btn-sm btn-light">Renew</button></form>
              <form method="post" action="/admin/loans/<?= (int) $l['id'] ?>/renew" data-confirm="Override the renewal rules for this loan? This is recorded in the audit log." data-reason="Reason for override" data-confirm-class="btn-warning" data-confirm-text="Override &amp; renew"><?= csrf_field() ?><input type="hidden" name="override" value="1"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn btn-sm btn-light" title="Renew with override">⚑</button></form>
            </div>
            <form class="d-inline" method="post" action="/admin/loans/<?= (int) $l['id'] ?>/lost" data-confirm="Declare “<?= e($l['title']) ?>” lost? The borrower will be charged the replacement cost and processing fee." data-reason="optional" data-reason-label="Note (optional)" data-confirm-class="btn-danger" data-confirm-text="Declare lost"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn btn-sm btn-light text-danger">Lost</button></form>
          <?php endif; ?>
          <a class="btn btn-sm btn-light" href="/admin/loans/<?= (int) $l['id'] ?>/receipt" target="_blank" title="Receipt"><i class="bi bi-printer"></i></a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'journal-bookmark', 'message' => 'No loans in this view.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
