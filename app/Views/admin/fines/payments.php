<?php
use App\Services\PaymentService;
$this->layout('app', ['title' => 'Payments', 'breadcrumbs' => ['Dashboard' => '/admin', 'Payments' => null]]);
$g = fn ($k) => $_GET[$k] ?? '';
$print = \App\Core\Session::get('print_receipt'); \App\Core\Session::forget('print_receipt');
?>
<?php $this->start('actions'); ?><a class="btn btn-primary btn-sm" href="/admin/payments/new"><i class="bi bi-cash me-1"></i>Record payment</a><?php $this->stop(); ?>
<?php if ($print): ?><div class="alert alert-success d-flex justify-content-between align-items-center">Payment saved.<a class="btn btn-sm btn-success" href="/admin/payments/<?= (int) $print ?>/receipt" target="_blank"><i class="bi bi-printer me-1"></i>Print official receipt</a></div><?php endif; ?>
<form class="card card-body mb-3" method="get"><div class="row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label small" for="q">Receipt no., student, reference</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($g('q')) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="from">From</label><input type="date" class="form-control form-control-sm" id="from" name="from" value="<?= e($g('from')) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="to">To</label><input type="date" class="form-control form-control-sm" id="to" name="to" value="<?= e($g('to')) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="method">Method</label><select class="form-select form-select-sm" id="method" name="method"><option value="">Any</option><?php foreach (PaymentService::METHODS as $k => $l): ?><option value="<?= $k ?>"<?= $g('method') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-1"><label class="form-label small" for="status">Status</label><select class="form-select form-select-sm" id="status" name="status"><option value="">Any</option><option<?= $g('status') === 'posted' ? ' selected' : '' ?>>posted</option><option<?= $g('status') === 'reversed' ? ' selected' : '' ?>>reversed</option></select></div>
  <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
</div></form>
<p class="small">Total collected (posted) in this view: <strong><?= e(money($sum)) ?></strong></p>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th class="text-end">Amount</th><th>Method / ref.</th><th>By</th><th>Status</th><th class="text-end"></th></tr></thead><tbody>
    <?php foreach ($list->items as $p): ?>
      <tr>
        <td class="font-monospace small"><?= e($p['receipt_no']) ?></td><td class="small"><?= e(fmt_datetime($p['paid_at'])) ?></td>
        <td class="small"><a href="/admin/students/<?= (int) $p['user_id'] ?>"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></a></td>
        <td class="text-end"><?= e(money($p['amount'])) ?></td>
        <td class="small"><?= e(PaymentService::METHODS[$p['method']] ?? $p['method']) ?><div class="text-muted"><?= e($p['reference_no'] ?? '') ?></div></td>
        <td class="small"><?= e($p['staff'] ?? '') ?></td>
        <td><?= status_badge($p['status']) ?><?= $p['status'] === 'reversed' ? '<div class="small text-muted">' . e($p['reversal_reason']) . '</div>' : '' ?></td>
        <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="/admin/payments/<?= (int) $p['id'] ?>/receipt" target="_blank"><i class="bi bi-printer"></i></a>
          <?php if ($p['status'] === 'posted'): ?><form class="d-inline" method="post" action="/admin/payments/<?= (int) $p['id'] ?>/reverse" data-confirm="Reverse payment <?= e($p['receipt_no']) ?>? The fines it paid will become unpaid again." data-reason="Reason for reversal" data-confirm-class="btn-danger" data-confirm-text="Reverse payment"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger">Reverse</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'receipt', 'message' => 'No payments found.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
