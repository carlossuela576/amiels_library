<?php
use App\Core\Money;
use App\Services\FineService;
$this->layout('app', ['title' => 'Fines', 'breadcrumbs' => ['Dashboard' => '/admin', 'Fines' => null]]);
?>
<?php $this->start('actions'); ?>
  <a class="btn btn-primary btn-sm" href="/admin/payments/new"><i class="bi bi-cash me-1"></i>Record payment</a>
  <button class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#chargeForm"><i class="bi bi-plus-lg me-1"></i>Add charge</button>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/fines/disputes">Disputes<?= $openDisputes ? ' <span class="badge text-bg-danger">' . $openDisputes . '</span>' : '' ?></a>
<?php $this->stop(); ?>
<div class="collapse mb-3" id="chargeForm"><div class="card card-body">
  <form method="post" action="/admin/fines/charge" class="row g-2 align-items-end"><?= csrf_field() ?>
    <div class="col-md-3"><label class="form-label small" for="cs">Student ID / username</label><input class="form-control form-control-sm" id="cs" name="student" required></div>
    <div class="col-md-2"><label class="form-label small" for="ct">Type</label><select class="form-select form-select-sm" id="ct" name="fine_type"><?php foreach (FineService::TYPES as $k => $l): if ($k === 'overdue') { continue; } ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small" for="ca">Amount (₱)</label><input class="form-control form-control-sm" id="ca" name="amount" inputmode="decimal" required></div>
    <div class="col-md-3"><label class="form-label small" for="cd">Description</label><input class="form-control form-control-sm" id="cd" name="description" maxlength="255" required></div>
    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Add charge</button></div>
  </form>
  <p class="form-text mb-0">Overdue fines are calculated automatically; lost and damage charges are normally created from the returns desk.</p>
</div></div>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
  <?php foreach (['open' => 'Outstanding', 'accruing' => 'Accruing', 'unpaid' => 'Unpaid', 'partially_paid' => 'Partially paid', 'disputed' => 'Disputed', 'paid' => 'Paid', 'waived' => 'Waived', 'reversed' => 'Reversed', 'all' => 'All'] as $k => $l): ?>
    <a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-light' ?>" href="/admin/fines?status=<?= $k ?>"><?= $l ?></a>
  <?php endforeach; ?>
  <form class="ms-auto d-flex gap-2" method="get"><input type="hidden" name="status" value="<?= e($status) ?>"><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Student or description" aria-label="Search"><button class="btn btn-sm btn-primary">Search</button></form>
</div>
<div class="row g-3 mb-3 small">
  <div class="col-auto">Charged: <strong><?= e(money($totals['amount'])) ?></strong></div>
  <div class="col-auto">Paid: <strong><?= e(money($totals['paid'])) ?></strong></div>
  <div class="col-auto">Waived: <strong><?= e(money($totals['waived'])) ?></strong></div>
  <div class="col-auto">Balance: <strong class="text-danger"><?= e(money(Money::toDecimal(Money::toCents($totals['amount']) - Money::toCents($totals['paid']) - Money::toCents($totals['waived'])))) ?></strong></div>
</div>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Date</th><th>Student</th><th>Charge</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Waived</th><th class="text-end">Balance</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
    <?php foreach ($list->items as $f): $bal = max(0, FineService::balanceCents($f)); ?>
      <tr>
        <td class="small text-nowrap"><?= e(fmt_date($f['created_at'])) ?></td>
        <td class="small"><a href="/admin/students/<?= (int) $f['user_id'] ?>"><?= e($f['first_name'] . ' ' . $f['last_name']) ?></a><div class="font-monospace text-muted"><?= e($f['student_no']) ?></div></td>
        <td class="small"><strong><?= e(FineService::TYPES[$f['fine_type']] ?? $f['fine_type']) ?></strong><div class="text-muted"><?= e($f['description']) ?></div></td>
        <td class="text-end small"><?= e(money($f['amount'])) ?></td><td class="text-end small"><?= e(money($f['amount_paid'])) ?></td><td class="text-end small"><?= e(money($f['amount_waived'])) ?></td>
        <td class="text-end fw-semibold"><?= e(money(Money::toDecimal($bal))) ?></td>
        <td><?= status_badge($f['status']) ?></td>
        <td class="text-end text-nowrap">
          <?php if (in_array($f['status'], ['accruing', 'unpaid', 'partially_paid'], true) && $bal > 0): ?>
            <a class="btn btn-sm btn-light" href="/admin/payments/new?student=<?= e(urlencode((string) $f['student_no'])) ?>">Pay</a>
            <button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#w<?= (int) $f['id'] ?>">Waive</button>
          <?php endif; ?>
          <?php if (!in_array($f['status'], ['reversed', 'waived'], true) && (float) $f['amount_paid'] == 0): ?>
            <form class="d-inline" method="post" action="/admin/fines/<?= (int) $f['id'] ?>/reverse" data-confirm="Reverse this charge entirely (e.g. it was created in error)?" data-reason="Reason" data-confirm-class="btn-danger" data-confirm-text="Reverse"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger">Reverse</button></form>
          <?php endif; ?>
        </td>
      </tr>
      <tr class="collapse" id="w<?= (int) $f['id'] ?>"><td colspan="9" class="bg-light">
        <form method="post" action="/admin/fines/<?= (int) $f['id'] ?>/waive" class="row g-2 align-items-end"><?= csrf_field() ?>
          <div class="col-md-3"><label class="form-label small">Amount to waive (blank = full balance <?= e(money(Money::toDecimal($bal))) ?>)</label><input class="form-control form-control-sm" name="amount" inputmode="decimal"></div>
          <div class="col-md-6"><label class="form-label small">Reason *</label><input class="form-control form-control-sm" name="reason" required maxlength="255"></div>
          <div class="col-md-3"><button class="btn btn-sm btn-warning w-100">Waive</button></div>
        </form>
      </td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'cash-coin', 'message' => 'No fines in this view.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
