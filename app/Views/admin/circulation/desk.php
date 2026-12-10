<?php
use App\Core\Money;
$this->layout('app', ['title' => 'Circulation desk', 'scripts' => ['desk.js'], 'breadcrumbs' => ['Dashboard' => '/admin', 'Circulation desk' => null]]);
$now = time();
?>
<div class="row g-4">
  <div class="col-lg-5">
    <div class="card mb-4"><div class="card-header"><span class="badge text-bg-primary me-2">1</span>Borrower</div><div class="card-body">
      <form method="get" action="/admin/circulation" class="position-relative" autocomplete="off">
        <label class="form-label small" for="student">Student ID, username, e-mail or name</label>
        <div class="input-group"><input class="form-control" id="student" name="student" value="<?= e($ident) ?>" data-patron-lookup<?= $patron ? '' : ' data-autofocus' ?> required><button class="btn btn-primary">Find</button></div>
        <div class="list-group position-absolute w-100 shadow-sm d-none" id="patronResults" style="z-index:20"></div>
      </form>
      <?php if (!empty($notFound)): ?><div class="alert alert-danger small mt-3 mb-0"><?= e($notFound) ?></div><?php endif; ?>
    </div></div>
    <?php if ($patron): $p = $patron; ?>
    <div class="card mb-4"><div class="card-body">
      <div class="d-flex justify-content-between align-items-start"><div><a class="h5 mb-0 d-block" href="/admin/students/<?= (int) $p['id'] ?>"><?= e(full_name($p)) ?></a><span class="font-monospace text-muted small"><?= e($p['student_no']) ?></span></div><?= status_badge($p['status']) ?></div>
      <div class="row text-center mt-3 g-2 small">
        <div class="col-4"><div class="fw-bold fs-5"><?= (int) $p['in_use'] ?>/<?= (int) $p['max'] ?></div>items in use</div>
        <div class="col-4"><div class="fw-bold fs-5 <?= count(array_filter($p['loans'], fn ($l) => strtotime($l['due_at']) < $now)) ? 'text-danger' : '' ?>"><?= count(array_filter($p['loans'], fn ($l) => strtotime($l['due_at']) < $now)) ?></div>overdue</div>
        <div class="col-4"><div class="fw-bold fs-5 <?= $p['outstanding'] ? 'text-danger' : '' ?>"><?= e(money(Money::toDecimal($p['outstanding']))) ?></div>fines</div>
      </div>
      <?php if ($p['blockers']): ?><div class="alert alert-warning small mt-3 mb-0"><strong>Checkout blocked:</strong><ul class="mb-0 ps-3"><?php foreach ($p['blockers'] as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul>
        <?php if ($p['outstanding']): ?><a class="btn btn-sm btn-outline-dark mt-2" href="/admin/payments/new?student=<?= e(urlencode($p['student_no'])) ?>">Record a payment</a><?php endif; ?></div>
      <?php else: ?><div class="alert alert-success small mt-3 mb-0"><i class="bi bi-check-circle me-1"></i>Eligible to borrow.</div><?php endif; ?>
    </div></div>
    <?php if ($p['ready']): ?>
    <div class="card mb-4"><div class="card-header">Waiting for pickup</div><ul class="list-group list-group-flush small">
      <?php foreach ($p['ready'] as $r): ?><li class="list-group-item d-flex justify-content-between align-items-center gap-2"><span><?= e($r['title']) ?><br><span class="font-monospace text-muted"><?= e($r['barcode'] ?? '') ?></span> · <?= $r['kind'] === 'hold' ? 'reservation' : 'request' ?> · by <?= e(fmt_date($r['deadline'])) ?></span>
        <?php if ($r['barcode']): ?><form method="post" action="/admin/circulation/checkout"><?= csrf_field() ?><input type="hidden" name="student" value="<?= e($p['student_no']) ?>"><input type="hidden" name="barcode" value="<?= e($r['barcode']) ?>"><button class="btn btn-sm btn-primary">Check out</button></form><?php endif; ?></li><?php endforeach; ?>
    </ul></div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
  <div class="col-lg-7">
    <div class="card mb-4"><div class="card-header"><span class="badge text-bg-primary me-2">2</span>Scan item to check out</div><div class="card-body">
      <?php if ($patron): ?>
        <form method="post" action="/admin/circulation/checkout" class="row g-2"><?= csrf_field() ?><input type="hidden" name="student" value="<?= e($patron['student_no']) ?>">
          <div class="col-md-9"><label class="visually-hidden" for="barcode">Barcode</label><input class="form-control form-control-lg font-monospace" id="barcode" name="barcode" placeholder="Scan or type barcode / accession no." autocomplete="off" data-autofocus required></div>
          <div class="col-md-3"><button class="btn btn-primary btn-lg w-100"<?= $patron['blockers'] ? ' title="The system will re-check eligibility"' : '' ?>>Check out</button></div>
        </form>
        <p class="form-text mb-0">Due date is set automatically from the circulation rules and moved to the next open day if it falls on a holiday or closed day. Scan more items one after another.</p>
      <?php else: ?><p class="text-muted small mb-0">Find the borrower first.</p><?php endif; ?>
    </div></div>
    <?php if ($patron): ?>
    <div class="card mb-4"><div class="card-header">Current loans (<?= count($patron['loans']) ?>)</div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Title</th><th>Due</th><th>Renewals</th><th></th></tr></thead><tbody>
      <?php foreach ($patron['loans'] as $l): $over = strtotime($l['due_at']) < $now; ?>
        <tr><td class="small"><?= e($l['title']) ?><div class="font-monospace text-muted"><?= e($l['barcode']) ?></div></td><td class="small<?= $over ? ' text-danger fw-semibold' : '' ?>"><?= e(fmt_date($l['due_at'])) ?></td><td class="small"><?= (int) $l['renewal_count'] ?>/<?= (int) $l['max_renewals'] ?></td>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="/admin/returns?barcode=<?= e(urlencode($l['barcode'])) ?>">Return</a>
            <form class="d-inline" method="post" action="/admin/loans/<?= (int) $l['id'] ?>/renew"><?= csrf_field() ?><input type="hidden" name="back" value="/admin/circulation?student=<?= e(urlencode($patron['student_no'])) ?>"><button class="btn btn-sm btn-light">Renew</button></form>
            <a class="btn btn-sm btn-light" href="/admin/loans/<?= (int) $l['id'] ?>/receipt" target="_blank" title="Receipt"><i class="bi bi-printer"></i></a></td></tr>
      <?php endforeach; ?>
      <?php if (!$patron['loans']): ?><tr><td colspan="4" class="small text-muted p-3">No books on loan.</td></tr><?php endif; ?>
      </tbody></table></div></div>
    <?php endif; ?>
    <div class="card"><div class="card-header">Checked out today</div><ul class="list-group list-group-flush small">
      <?php foreach ($today as $t): ?><li class="list-group-item d-flex justify-content-between gap-2"><span><?= e($t['title']) ?> <span class="font-monospace text-muted"><?= e($t['barcode']) ?></span> → <?= e($t['first_name'] . ' ' . $t['last_name']) ?></span><span class="text-nowrap"><a href="/admin/loans/<?= (int) $t['id'] ?>/receipt" target="_blank">receipt</a> · <?= e(date('g:i A', strtotime($t['checked_out_at']))) ?></span></li><?php endforeach; ?>
      <?php if (!$today): ?><li class="list-group-item text-muted">No checkouts yet today.</li><?php endif; ?></ul></div>
  </div>
</div>
