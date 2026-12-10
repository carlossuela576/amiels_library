<?php
use App\Services\PaymentService;
$this->layout('app', ['title' => 'My payments', 'breadcrumbs' => ['Dashboard' => '/student', 'Fines' => '/student/fines', 'Payments' => null]]);
?>
<div class="card">
  <?php if ($rows): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Receipt no.</th><th>Date</th><th class="text-end">Amount</th><th>Method</th><th>Reference</th><th>Received by</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $p): ?>
      <tr><td class="font-monospace"><?= e($p['receipt_no']) ?></td><td class="small"><?= e(fmt_datetime($p['paid_at'])) ?></td><td class="text-end"><?= e(money($p['amount'])) ?></td>
        <td><?= e(PaymentService::METHODS[$p['method']] ?? $p['method']) ?></td><td class="small"><?= e($p['reference_no'] ?: '—') ?></td><td class="small"><?= e($p['staff'] ?: '—') ?></td>
        <td><?= status_badge($p['status']) ?><?= $p['status'] === 'reversed' ? '<div class="small text-muted">' . e($p['reversal_reason']) . '</div>' : '' ?></td>
        <td><a class="btn btn-sm btn-light" href="/student/payments/<?= (int) $p['id'] ?>/receipt" target="_blank"><i class="bi bi-printer me-1"></i>Receipt</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'receipt', 'message' => 'No payments recorded.']) ?><?php endif; ?>
</div>
