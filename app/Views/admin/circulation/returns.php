<?php
use App\Core\Money;
$this->layout('app', ['title' => 'Returns', 'scripts' => [], 'breadcrumbs' => ['Dashboard' => '/admin', 'Returns' => null]]);
?>
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card mb-4"><div class="card-header">Scan returned item</div><div class="card-body">
      <form method="get" action="/admin/returns" class="input-group">
        <label class="visually-hidden" for="barcode">Barcode</label>
        <input class="form-control form-control-lg font-monospace" id="barcode" name="barcode" value="<?= $loan ? '' : e($barcode) ?>" placeholder="Barcode or accession no." autocomplete="off"<?= $loan ? '' : ' data-autofocus' ?> required>
        <button class="btn btn-primary">Look up</button>
      </form>
      <?php if (!empty($notFound)): ?><div class="alert alert-danger small mt-3 mb-0"><?= e($notFound) ?></div><?php endif; ?>
    </div></div>
    <?php if ($loan): $late = $loan['preview_days'] > 0; ?>
    <div class="card border-primary mb-4"><div class="card-header bg-primary text-white">Confirm return</div><div class="card-body">
      <h3 class="h6 mb-1"><?= e($loan['title']) ?> <span class="font-monospace text-muted small"><?= e($loan['barcode']) ?></span></h3>
      <div class="small mb-3">Borrower: <a href="/admin/students/<?= (int) $loan['user_id'] ?>"><?= e($loan['first_name'] . ' ' . $loan['last_name']) ?></a> (<?= e($loan['student_no']) ?>) · out <?= e(fmt_date($loan['checked_out_at'])) ?> · due <strong class="<?= $late ? 'text-danger' : '' ?>"><?= e(fmt_date($loan['due_at'])) ?></strong></div>
      <?php if ($late): ?><div class="alert alert-warning small py-2"><?= (int) $loan['preview_days'] ?> chargeable day(s) late. Overdue fine: <strong><?= e(Money::format($loan['preview_fine'], true)) ?></strong><?= $loan['preview_fine'] === 0 ? ' (within grace period)' : '' ?></div><?php endif; ?>
      <?php if ($loan['waiting']): ?><div class="alert alert-info small py-2"><i class="bi bi-hourglass-split me-1"></i><?= (int) $loan['waiting'] ?> reservation(s) waiting — the copy will be set aside for the next borrower.</div><?php endif; ?>
      <form method="post" action="/admin/returns" class="row g-2"><?= csrf_field() ?><input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>">
        <div class="col-md-6"><label class="form-label small" for="outcome">Outcome</label><select class="form-select" id="outcome" name="outcome">
          <option value="normal">Returned — normal</option><option value="damaged">Returned — damaged</option><option value="lost">Not returned — declare lost</option></select></div>
        <div class="col-md-6"><label class="form-label small" for="condition">Condition now</label><select class="form-select" id="condition" name="condition">
          <?php foreach (['new', 'good', 'fair', 'poor', 'damaged'] as $c): ?><option<?= $c === $loan['condition'] ? ' selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6" data-show-when="outcome=damaged"><label class="form-label small" for="damage_amount">Damage charge (₱)</label><input class="form-control" id="damage_amount" name="damage_amount" inputmode="decimal" placeholder="0.00"></div>
        <div class="col-12" data-show-when="outcome=lost"><div class="alert alert-danger small py-2 mb-0">The replacement cost (<?= $loan['acquisition_cost'] ? e(money($loan['acquisition_cost'])) : 'default' ?>) plus the processing fee will be charged, and the copy marked lost.</div></div>
        <div class="col-12"><label class="form-label small" for="notes">Notes</label><input class="form-control" id="notes" name="notes" maxlength="255"></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Process return</button><a class="btn btn-light" href="/admin/returns">Cancel</a></div>
      </form>
    </div></div>
    <?php endif; ?>
  </div>
  <div class="col-lg-6"><div class="card"><div class="card-header">Recent returns</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Title</th><th>Borrower</th><th>When</th><th>Late</th><th class="text-end">Charged</th></tr></thead><tbody>
    <?php foreach ($recent as $r): ?><tr><td class="small"><?= e($r['title']) ?><div class="font-monospace text-muted"><?= e($r['barcode']) ?></div></td><td class="small"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></td><td class="small"><?= e(fmt_datetime($r['returned_at'])) ?></td><td class="small"><?= (int) $r['days_late'] ?>d <?= $r['outcome'] === 'damaged' ? status_badge('damaged') : '' ?></td><td class="text-end small"><?= e(money($r['fine_assessed'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="5" class="small text-muted p-3">No returns yet.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
</div>
