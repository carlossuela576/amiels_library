<?php
use App\Core\Money;
use App\Services\FineService;
$this->layout('app', ['title' => 'My fines', 'breadcrumbs' => ['Dashboard' => '/student', 'Fines' => null]]);
?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><?= $this->partial('stat', ['icon' => 'cash-coin', 'value' => money(Money::toDecimal($outstanding)), 'label' => 'Total outstanding', 'color' => $outstanding ? 'red' : 'green']) ?></div>
  <div class="col-md-4"><?= $this->partial('stat', ['icon' => 'wallet2', 'value' => money(Money::toDecimal($collectible)), 'label' => 'Payable now (excl. disputed)', 'color' => 'gold']) ?></div>
  <div class="col-md-4"><?= $this->partial('stat', ['icon' => 'receipt', 'value' => 'History', 'label' => 'View my payments', 'href' => '/student/payments', 'color' => 'navy']) ?></div>
</div>
<p class="small text-muted">Pay at the circulation desk; you will receive an official receipt. Accounts with more than <?= e(money(setting('max_outstanding_fine', '100.00'))) ?> in unpaid fines cannot borrow.</p>
<div class="card mb-4">
  <div class="card-header">Charges</div>
  <?php if ($fines): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Date</th><th>Reason</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Waived</th><th class="text-end">Balance</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($fines as $f): $bal = FineService::balanceCents($f); ?>
      <tr>
        <td class="small text-nowrap"><?= e(fmt_date($f['created_at'])) ?></td>
        <td><div class="small fw-semibold"><?= e(FineService::TYPES[$f['fine_type']] ?? $f['fine_type']) ?></div><div class="small text-muted"><?= e($f['description']) ?></div></td>
        <td class="text-end"><?= e(money($f['amount'])) ?></td><td class="text-end"><?= e(money($f['amount_paid'])) ?></td><td class="text-end"><?= e(money($f['amount_waived'])) ?></td>
        <td class="text-end fw-semibold"><?= e(money(Money::toDecimal(max(0, $bal)))) ?></td>
        <td><?= status_badge($f['status']) ?><?= $f['status'] === 'accruing' ? '<div class="small text-muted">still increasing</div>' : '' ?></td>
        <td class="text-end">
          <?php if (in_array($f['status'], FineService::COLLECTIBLE, true) && !$f['open_dispute']): ?>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#dispute<?= (int) $f['id'] ?>">Dispute</button>
          <?php endif; ?>
        </td>
      </tr>
      <tr class="collapse" id="dispute<?= (int) $f['id'] ?>"><td colspan="8" class="bg-light">
        <form method="post" action="/student/fines/<?= (int) $f['id'] ?>/dispute" class="row g-2 align-items-end"><?= csrf_field() ?>
          <div class="col-md-9"><label class="form-label small" for="r<?= (int) $f['id'] ?>">Why is this charge incorrect?</label><textarea class="form-control form-control-sm" id="r<?= (int) $f['id'] ?>" name="reason" rows="2" minlength="10" maxlength="1000" required></textarea></div>
          <div class="col-md-3"><button class="btn btn-sm btn-primary w-100">Submit dispute</button></div>
        </form>
      </td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'emoji-smile', 'message' => 'You have no fines. Thank you for returning books on time!']) ?><?php endif; ?>
</div>
<?php if ($disputes): ?>
<div class="card">
  <div class="card-header">My disputes</div>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Submitted</th><th>Charge</th><th>Reason</th><th>Status</th><th>Resolution</th><th></th></tr></thead><tbody>
    <?php foreach ($disputes as $d): ?>
      <tr><td class="small"><?= e(fmt_date($d['created_at'])) ?></td><td class="small"><?= e($d['description']) ?></td><td class="small"><?= e($d['reason']) ?></td>
        <td><?= status_badge($d['status']) ?></td><td class="small"><?= e($d['resolution'] ?? '—') ?></td>
        <td><?php if ($d['status'] === 'open'): ?><form method="post" action="/student/disputes/<?= (int) $d['id'] ?>/withdraw" data-confirm="Withdraw this dispute? Collection of the fine will resume."><?= csrf_field() ?><button class="btn btn-sm btn-light">Withdraw</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php endif; ?>
