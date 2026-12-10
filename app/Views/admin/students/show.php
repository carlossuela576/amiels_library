<?php
use App\Core\Money;
use App\Services\FineService;
use App\Services\PaymentService;
$this->layout('app', ['title' => full_name($s), 'breadcrumbs' => ['Dashboard' => '/admin', 'Students' => '/admin/students', full_name($s) => null]]);
$now = time();
$open = array_filter($loans, fn ($l) => $l['returned_at'] === null && in_array($l['status'], ['borrowed', 'overdue'], true));
?>
<?php $this->start('actions'); ?>
  <a class="btn btn-primary btn-sm" href="/admin/circulation?student=<?= e(urlencode($s['student_no'])) ?>"><i class="bi bi-upc-scan me-1"></i>Check out to student</a>
  <a class="btn btn-outline-primary btn-sm" href="/admin/payments/new?student=<?= e(urlencode($s['student_no'])) ?>"><i class="bi bi-cash me-1"></i>Record payment</a>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/students/<?= (int) $s['id'] ?>/edit"><i class="bi bi-pencil me-1"></i>Edit</a>
<?php $this->stop(); ?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card mb-4"><div class="card-body">
      <div class="d-flex justify-content-between align-items-start"><div><h2 class="h5 mb-0"><?= e(full_name($s)) ?></h2><div class="font-monospace text-muted"><?= e($s['student_no']) ?></div></div><?= status_badge($s['status']) ?></div>
      <?php if ($s['status_reason']): ?><div class="small text-muted mt-1">Reason: <?= e($s['status_reason']) ?></div><?php endif; ?>
      <dl class="row small mt-3 mb-0">
        <dt class="col-5 text-muted fw-normal">Username</dt><dd class="col-7"><?= e($s['username']) ?></dd>
        <dt class="col-5 text-muted fw-normal">E-mail</dt><dd class="col-7 text-break"><?= e($s['email']) ?> <?= $s['email_verified_at'] ? '<i class="bi bi-patch-check-fill text-success" title="Verified"></i>' : '<span class="badge text-bg-warning text-dark">unverified</span>' ?></dd>
        <dt class="col-5 text-muted fw-normal">Contact</dt><dd class="col-7"><?= e($s['contact_number'] ?: '—') ?></dd>
        <dt class="col-5 text-muted fw-normal">Department</dt><dd class="col-7"><?= e($s['department'] ?? '—') ?></dd>
        <dt class="col-5 text-muted fw-normal">Course / year</dt><dd class="col-7"><?= e(($s['course'] ?: '—') . ($s['year_level'] ? ' · Yr ' . $s['year_level'] : '')) ?></dd>
        <dt class="col-5 text-muted fw-normal">Category</dt><dd class="col-7"><?= e($s['category']) ?></dd>
        <dt class="col-5 text-muted fw-normal">Registered</dt><dd class="col-7"><?= e(fmt_date($s['created_at'])) ?></dd>
        <dt class="col-5 text-muted fw-normal">Last login</dt><dd class="col-7"><?= e(fmt_datetime($s['last_login_at'])) ?></dd>
        <dt class="col-5 text-muted fw-normal">Outstanding</dt><dd class="col-7 <?= $outstanding ? 'text-danger fw-semibold' : '' ?>"><?= e(money(Money::toDecimal($outstanding))) ?></dd>
      </dl>
    </div></div>
    <?php if ($blockers): ?><div class="alert alert-warning small"><strong>Cannot borrow:</strong><ul class="mb-0 ps-3"><?php foreach ($blockers as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <div class="card"><div class="card-header">Account actions</div><div class="card-body d-grid gap-2">
      <?php if ($s['status'] === 'pending'): ?>
        <form method="post" action="/admin/students/<?= (int) $s['id'] ?>/verify"><?= csrf_field() ?><button class="btn btn-success btn-sm w-100"><i class="bi bi-check2-circle me-1"></i>Verify &amp; activate</button></form>
      <?php endif; ?>
      <?php if ($s['status'] === 'active'): ?>
        <form method="post" action="/admin/students/<?= (int) $s['id'] ?>/status" data-confirm="Suspend this account? The student will not be able to borrow, request, reserve or book appointments. Pending requests will be rejected." data-reason="Reason for suspension" data-confirm-class="btn-warning" data-confirm-text="Suspend"><?= csrf_field() ?><input type="hidden" name="status" value="suspended"><button class="btn btn-outline-warning btn-sm w-100"><i class="bi bi-pause-circle me-1"></i>Suspend</button></form>
      <?php elseif (in_array($s['status'], ['suspended', 'archived'], true)): ?>
        <form method="post" action="/admin/students/<?= (int) $s['id'] ?>/status" data-confirm="Re-activate this account?"><?= csrf_field() ?><input type="hidden" name="status" value="active"><button class="btn btn-outline-success btn-sm w-100"><i class="bi bi-play-circle me-1"></i>Re-activate</button></form>
      <?php endif; ?>
      <?php if ($s['status'] !== 'archived'): ?>
        <form method="post" action="/admin/students/<?= (int) $s['id'] ?>/status" data-confirm="Archive this account? Records are kept; the student can no longer sign in. All loans must be returned first." data-reason="Reason for archiving" data-confirm-class="btn-danger" data-confirm-text="Archive"><?= csrf_field() ?><input type="hidden" name="status" value="archived"><button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-archive me-1"></i>Archive</button></form>
      <?php endif; ?>
      <form method="post" action="/admin/students/<?= (int) $s['id'] ?>/reset-link" data-confirm="E-mail a password reset link to <?= e($s['email']) ?>?"><?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm w-100"><i class="bi bi-key me-1"></i>Send password reset link</button></form>
      <?php if (!$hasHistory && $s['status'] === 'pending'): ?>
        <form method="post" action="/admin/students/<?= (int) $s['id'] ?>/delete" data-confirm="Permanently delete this pending registration? This cannot be undone." data-confirm-class="btn-danger" data-confirm-text="Delete"><?= csrf_field() ?><button class="btn btn-link btn-sm text-danger w-100">Delete registration</button></form>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-lg-8">
    <ul class="nav nav-tabs" role="tablist">
      <?php foreach (['loans' => 'Loans (' . count($open) . ' open)', 'requests' => 'Requests', 'holds' => 'Reservations', 'fines' => 'Fines & payments', 'appts' => 'Appointments', 'log' => 'Account log'] as $k => $lbl): ?>
        <li class="nav-item" role="presentation"><button class="nav-link<?= $k === 'loans' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#t-<?= $k ?>" type="button" role="tab"><?= e($lbl) ?></button></li>
      <?php endforeach; ?>
    </ul>
    <div class="tab-content card border-top-0 rounded-top-0">
      <div class="tab-pane fade show active" id="t-loans" role="tabpanel"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Title</th><th>Out</th><th>Due</th><th>Returned</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($loans as $l): $over = !$l['returned_at'] && strtotime($l['due_at']) < $now; ?>
          <tr><td class="small"><?= e($l['title']) ?><div class="font-monospace text-muted"><?= e($l['barcode']) ?></div></td><td class="small"><?= e(fmt_date($l['checked_out_at'])) ?></td>
            <td class="small<?= $over ? ' text-danger fw-semibold' : '' ?>"><?= e(fmt_date($l['due_at'])) ?></td><td class="small"><?= e(fmt_date($l['returned_at'])) ?></td>
            <td><?= status_badge($over ? 'overdue' : $l['status']) ?></td><td><a class="btn btn-sm btn-light" href="/admin/loans/<?= (int) $l['id'] ?>/receipt" target="_blank" title="Receipt"><i class="bi bi-printer"></i></a></td></tr>
        <?php endforeach; ?>
        <?php if (!$loans): ?><tr><td colspan="6" class="text-muted small p-3">No loans.</td></tr><?php endif; ?>
      </tbody></table></div></div>
      <div class="tab-pane fade" id="t-requests" role="tabpanel"><div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>Title</th><th>Date</th><th>Status</th><th>Note</th></tr></thead><tbody>
        <?php foreach ($requests as $r): ?><tr><td class="small"><?= e($r['title']) ?></td><td class="small"><?= e(fmt_datetime($r['created_at'])) ?></td><td><?= status_badge($r['status']) ?></td><td class="small"><?= e($r['rejection_reason'] ?: $r['student_note'] ?: '') ?></td></tr><?php endforeach; ?>
        <?php if (!$requests): ?><tr><td colspan="4" class="text-muted small p-3">No requests.</td></tr><?php endif; ?>
      </tbody></table></div></div>
      <div class="tab-pane fade" id="t-holds" role="tabpanel"><div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>Title</th><th>Placed</th><th>Status</th><th>Note</th></tr></thead><tbody>
        <?php foreach ($holds as $h): ?><tr><td class="small"><?= e($h['title']) ?></td><td class="small"><?= e(fmt_datetime($h['queued_at'])) ?></td><td><?= status_badge($h['status']) ?></td><td class="small"><?= e($h['close_reason'] ?? '') ?></td></tr><?php endforeach; ?>
        <?php if (!$holds): ?><tr><td colspan="4" class="text-muted small p-3">No reservations.</td></tr><?php endif; ?>
      </tbody></table></div></div>
      <div class="tab-pane fade" id="t-fines" role="tabpanel">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
          <thead><tr><th>Date</th><th>Type</th><th>Description</th><th class="text-end">Amount</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody>
          <?php foreach ($fines as $f): ?><tr><td class="small"><?= e(fmt_date($f['created_at'])) ?></td><td class="small"><?= e(FineService::TYPES[$f['fine_type']] ?? $f['fine_type']) ?></td><td class="small"><?= e($f['description']) ?></td>
            <td class="text-end"><?= e(money($f['amount'])) ?></td><td class="text-end"><?= e(money(Money::toDecimal(max(0, FineService::balanceCents($f))))) ?></td><td><?= status_badge($f['status']) ?></td></tr><?php endforeach; ?>
          <?php if (!$fines): ?><tr><td colspan="6" class="text-muted small p-3">No fines.</td></tr><?php endif; ?>
        </tbody></table></div>
        <h3 class="h6 px-3 pt-3">Payments</h3>
        <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Receipt</th><th>Date</th><th class="text-end">Amount</th><th>Method</th><th>Status</th></tr></thead><tbody>
          <?php foreach ($payments as $p): ?><tr><td><a class="font-monospace small" href="/admin/payments/<?= (int) $p['id'] ?>/receipt" target="_blank"><?= e($p['receipt_no']) ?></a></td><td class="small"><?= e(fmt_datetime($p['paid_at'])) ?></td><td class="text-end"><?= e(money($p['amount'])) ?></td><td class="small"><?= e(PaymentService::METHODS[$p['method']] ?? $p['method']) ?></td><td><?= status_badge($p['status']) ?></td></tr><?php endforeach; ?>
          <?php if (!$payments): ?><tr><td colspan="5" class="text-muted small p-3">No payments.</td></tr><?php endif; ?>
        </tbody></table></div>
      </div>
      <div class="tab-pane fade" id="t-appts" role="tabpanel"><div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>Service</th><th>When</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($appts as $a): ?><tr><td class="small"><?= e($a['service']) ?></td><td class="small"><?= e(fmt_datetime($a['start_at'])) ?></td><td><?= status_badge($a['status']) ?></td></tr><?php endforeach; ?>
        <?php if (!$appts): ?><tr><td colspan="3" class="text-muted small p-3">No appointments.</td></tr><?php endif; ?>
      </tbody></table></div></div>
      <div class="tab-pane fade" id="t-log" role="tabpanel"><ul class="list-group list-group-flush small">
        <?php foreach ($audit as $a): ?><li class="list-group-item d-flex justify-content-between gap-2"><span><?= e($a['summary']) ?> <span class="text-muted">by <?= e($a['actor'] ?? 'system') ?></span></span><span class="text-muted text-nowrap"><?= e(fmt_datetime($a['created_at'])) ?></span></li><?php endforeach; ?>
        <?php if (!$audit): ?><li class="list-group-item text-muted">No account changes recorded.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
</div>
