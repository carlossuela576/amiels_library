<?php
use App\Core\Money;
use App\Services\FineService;
$this->layout('app', ['title' => 'Fine disputes', 'breadcrumbs' => ['Dashboard' => '/admin', 'Fines' => '/admin/fines', 'Disputes' => null]]);
?>
<div class="d-flex gap-2 mb-3"><?php foreach (['open' => 'Open', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn', 'all' => 'All'] as $k => $l): ?><a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-light' ?>" href="/admin/fines/disputes?status=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>
<?php foreach ($rows as $d): $bal = max(0, FineService::balanceCents($d)); ?>
<div class="card mb-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <div><a class="fw-semibold" href="/admin/students/<?= (int) $d['uid'] ?>"><?= e($d['first_name'] . ' ' . $d['last_name']) ?></a> <span class="font-monospace text-muted small"><?= e($d['student_no']) ?></span>
      <div class="small"><?= e(FineService::TYPES[$d['fine_type']] ?? '') ?> — <?= e($d['description']) ?> · <?= e(money($d['amount'])) ?> (balance <?= e(money(Money::toDecimal($bal))) ?>)</div></div>
    <div class="text-end small"><?= status_badge($d['status']) ?><div class="text-muted"><?= e(fmt_datetime($d['created_at'])) ?></div></div>
  </div>
  <blockquote class="border-start border-3 ps-3 my-3 small"><?= nl2br(e($d['reason'])) ?></blockquote>
  <?php if ($d['status'] === 'open'): ?>
    <form method="post" action="/admin/disputes/<?= (int) $d['id'] ?>/resolve" class="row g-2 align-items-end"><?= csrf_field() ?>
      <div class="col-md-2"><label class="form-label small">Decision</label><select class="form-select form-select-sm" name="decision" id="dec<?= (int) $d['id'] ?>"><option value="accepted">Accept</option><option value="rejected">Reject</option></select></div>
      <div class="col-md-2"><label class="form-label small">Waive (₱)</label><input class="form-control form-control-sm" name="waive_amount" placeholder="<?= e(Money::toDecimal($bal)) ?>" inputmode="decimal" title="Blank = full balance when accepting"></div>
      <div class="col-md-6"><label class="form-label small">Resolution note (sent to the student) *</label><input class="form-control form-control-sm" name="resolution" required maxlength="500"></div>
      <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Resolve</button></div>
    </form>
    <p class="form-text mb-0">Accepting waives the given amount (or the full balance). Rejecting resumes collection of the fine.</p>
  <?php else: ?>
    <div class="small"><strong>Resolution:</strong> <?= e($d['resolution'] ?? '—') ?> <span class="text-muted">· <?= e($d['resolver'] ?? '') ?> <?= e(fmt_datetime($d['resolved_at'])) ?></span></div>
  <?php endif; ?>
</div></div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="card"><?= $this->partial('empty', ['icon' => 'chat-square-text', 'message' => 'No disputes in this view.']) ?></div><?php endif; ?>
