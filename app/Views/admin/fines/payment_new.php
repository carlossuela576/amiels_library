<?php
use App\Core\Money;
use App\Services\FineService;
use App\Services\PaymentService;
$this->layout('app', ['title' => 'Record payment', 'breadcrumbs' => ['Dashboard' => '/admin', 'Payments' => '/admin/payments', 'Record' => null]]);
?>
<div class="row g-4">
  <div class="col-lg-4"><div class="card"><div class="card-header">Student</div><div class="card-body">
    <form method="get" class="input-group"><input class="form-control" name="student" value="<?= e($ident) ?>" placeholder="Student ID or username" aria-label="Student"<?= $student ? '' : ' data-autofocus' ?> required><button class="btn btn-primary">Find</button></form>
    <?php if (!empty($notFound)): ?><div class="alert alert-danger small mt-3 mb-0"><?= e($notFound) ?></div><?php endif; ?>
    <?php if ($student): ?><div class="mt-3"><a class="fw-semibold" href="/admin/students/<?= (int) $student['id'] ?>"><?= e(full_name($student)) ?></a><div class="font-monospace small text-muted"><?= e($student['student_no']) ?></div>
      <div class="mt-2">Payable now: <strong class="fs-5"><?= e(money(Money::toDecimal($collectible))) ?></strong></div></div><?php endif; ?>
  </div></div></div>
  <?php if ($student): ?>
  <div class="col-lg-8"><form method="post" action="/admin/payments" class="card"><div class="card-header">Payment</div><div class="card-body"><?= csrf_field() ?>
    <input type="hidden" name="user_id" value="<?= (int) $student['id'] ?>">
    <?php if ($fines): ?>
    <table class="table table-sm align-middle"><thead><tr><th style="width:32px"></th><th>Charge</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($fines as $f): $bal = max(0, FineService::balanceCents($f)); $ok = in_array($f['status'], FineService::COLLECTIBLE, true); ?>
        <tr class="<?= $ok ? '' : 'text-muted' ?>"><td><input class="form-check-input" type="checkbox" name="fine_ids[]" value="<?= (int) $f['id'] ?>" aria-label="Apply to this fine"<?= $ok ? '' : ' disabled' ?>></td>
          <td class="small"><?= e(FineService::TYPES[$f['fine_type']] ?? '') ?> — <?= e($f['description']) ?></td><td class="text-end"><?= e(money(Money::toDecimal($bal))) ?></td><td><?= status_badge($f['status']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <p class="form-text">Tick specific fines to pay them, or leave all unticked to apply the payment to the oldest fines first. Disputed fines cannot be paid until resolved. Overpayments are rejected.</p>
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label" for="amount">Amount (₱) *</label><input class="form-control form-control-lg" id="amount" name="amount" value="<?= e(Money::toDecimal($collectible)) ?>" inputmode="decimal" required></div>
      <div class="col-md-4"><label class="form-label" for="method">Method *</label><select class="form-select form-select-lg" id="method" name="method"><?php foreach (PaymentService::METHODS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4" data-show-when="method=gcash,bank_transfer,card,other"><label class="form-label" for="reference_no">Reference no. *</label><input class="form-control form-control-lg" id="reference_no" name="reference_no" maxlength="100"></div>
      <div class="col-12"><label class="form-label" for="notes">Notes</label><input class="form-control" id="notes" name="notes" maxlength="255"></div>
    </div>
    <?php else: ?><p class="text-muted mb-0">This student has no outstanding fines.</p><?php endif; ?>
  </div><?php if ($fines && $collectible > 0): ?><div class="card-footer"><button class="btn btn-primary">Record payment &amp; issue receipt</button></div><?php endif; ?></form></div>
  <?php endif; ?>
</div>
