<?php
$this->layout('app', ['title' => 'Dashboard', 'charts' => true]);
$b = $d['books']; $us = $d['users']; $tx = $d['tx']; $m = $d['money'];
$navy = '#1f3a5f'; $teal = '#2a9d8f'; $gold = '#e9a23b';
$trend = ['type' => 'line', 'data' => ['labels' => $d['trend']['labels'], 'datasets' => [
    ['label' => 'Checkouts', 'data' => $d['trend']['checkouts'], 'borderColor' => $navy, 'backgroundColor' => $navy, 'tension' => .3],
    ['label' => 'Returns', 'data' => $d['trend']['returns'], 'borderColor' => $teal, 'backgroundColor' => $teal, 'tension' => .3],
]], 'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]];
$cats = ['type' => 'bar', 'data' => ['labels' => array_column($d['categories'], 'name'), 'datasets' => [
    ['label' => 'Loans', 'data' => array_map('intval', array_column($d['categories'], 'n')), 'backgroundColor' => $gold, 'borderRadius' => 4],
]], 'options' => ['indexAxis' => 'y', 'responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]];
$copies = ['type' => 'doughnut', 'data' => ['labels' => ['Available', 'Borrowed', 'Reserved/allocated', 'Damaged/repair', 'Lost/missing'], 'datasets' => [
    ['data' => [$b['available'], $b['borrowed'], $b['reserved'], $b['damaged'], $b['lost']], 'backgroundColor' => [$teal, $navy, $gold, '#e76f51', '#9aa5b1']],
]], 'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]]];
$j = fn ($x) => json_encode($x, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<?php $this->start('actions'); ?>
  <a class="btn btn-primary btn-sm" href="/admin/circulation"><i class="bi bi-upc-scan me-1"></i>Check out</a>
  <a class="btn btn-outline-primary btn-sm" href="/admin/returns"><i class="bi bi-box-arrow-in-down me-1"></i>Return</a>
  <a class="btn btn-outline-primary btn-sm" href="/admin/books/new"><i class="bi bi-plus-lg me-1"></i>Add book</a>
<?php $this->stop(); ?>

<?php if ($tx['pending'] || $m['disputes'] || $us['pending']): ?>
<div class="alert alert-light border d-flex flex-wrap gap-3 small">
  <strong><i class="bi bi-bell me-1"></i>Needs attention:</strong>
  <?php if ($tx['pending']): ?><a href="/admin/requests?status=pending"><?= (int) $tx['pending'] ?> request(s) to review</a><?php endif; ?>
  <?php if ($us['pending']): ?><a href="/admin/students?status=pending"><?= (int) $us['pending'] ?> registration(s) pending</a><?php endif; ?>
  <?php if ($m['disputes']): ?><a href="/admin/fines/disputes"><?= (int) $m['disputes'] ?> open fine dispute(s)</a><?php endif; ?>
</div>
<?php endif; ?>

<h2 class="h6 text-uppercase text-muted mb-2">Collection</h2>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'book', 'value' => $b['titles'], 'label' => 'Titles', 'href' => '/admin/books', 'color' => 'navy']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'stack', 'value' => $b['copies'], 'label' => 'Copies', 'href' => '/admin/inventory', 'color' => 'navy']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'check2-circle', 'value' => $b['available'], 'label' => 'Available', 'href' => '/admin/inventory?status=available', 'color' => 'green']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'journal-arrow-up', 'value' => $b['borrowed'], 'label' => 'Borrowed', 'href' => '/admin/loans', 'color' => 'teal']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'bookmark-star', 'value' => $b['reserved'], 'label' => 'Reserved / allocated', 'href' => '/admin/holds', 'color' => 'gold']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'question-octagon', 'value' => $b['lost'], 'label' => 'Lost / missing', 'href' => '/admin/inventory?status=lost', 'color' => 'red']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'bandaid', 'value' => $b['damaged'], 'label' => 'Damaged / repair', 'href' => '/admin/inventory?status=damaged', 'color' => 'red']) ?></div>
</div>
<h2 class="h6 text-uppercase text-muted mb-2">Circulation &amp; users</h2>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'inbox', 'value' => $tx['pending'], 'label' => 'Pending requests', 'href' => '/admin/requests?status=pending', 'color' => 'gold']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'bag-check', 'value' => $tx['awaiting'], 'label' => 'Awaiting pickup', 'href' => '/admin/requests?status=approved', 'color' => 'teal']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'exclamation-octagon', 'value' => $tx['overdue'], 'label' => 'Overdue loans', 'href' => '/admin/loans?status=overdue', 'color' => 'red']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'hourglass-split', 'value' => $tx['holds_waiting'], 'label' => 'Holds waiting', 'href' => '/admin/holds', 'color' => 'purple']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'arrow-left-right', 'value' => $tx['today_out'] . ' / ' . $tx['today_in'], 'label' => 'Today out / in', 'color' => 'navy']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'people', 'value' => $us['active'], 'label' => 'Active students', 'href' => '/admin/students', 'color' => 'navy']) ?></div>
  <div class="col-6 col-md-3 col-xl"><?= $this->partial('stat', ['icon' => 'person-x', 'value' => $us['suspended'], 'label' => 'Suspended', 'href' => '/admin/students?status=suspended', 'color' => 'red']) ?></div>
</div>
<h2 class="h6 text-uppercase text-muted mb-2">Fines &amp; payments</h2>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><?= $this->partial('stat', ['icon' => 'cash-stack', 'value' => money($m['outstanding']), 'label' => 'Outstanding fines', 'href' => '/admin/fines', 'color' => 'red']) ?></div>
  <div class="col-6 col-md-3"><?= $this->partial('stat', ['icon' => 'wallet2', 'value' => money($m['collected_month']), 'label' => 'Collected this month', 'href' => '/admin/payments', 'color' => 'green']) ?></div>
  <div class="col-6 col-md-3"><?= $this->partial('stat', ['icon' => 'piggy-bank', 'value' => money($m['collected']), 'label' => 'Collected (all time)', 'href' => '/admin/reports/collections_monthly', 'color' => 'teal']) ?></div>
  <div class="col-6 col-md-3"><?= $this->partial('stat', ['icon' => 'slash-circle', 'value' => money($m['waived']), 'label' => 'Waived (all time)', 'href' => '/admin/reports/adjustments', 'color' => 'gold']) ?></div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Borrowing trend (6 months)</div><div class="card-body"><div style="height:260px"><canvas data-chart="chTrend" aria-label="Checkouts and returns per month"></canvas></div></div></div></div>
  <div class="col-lg-3 col-md-6"><div class="card h-100"><div class="card-header">Copy status</div><div class="card-body"><div style="height:260px"><canvas data-chart="chCopies" aria-label="Copies by status"></canvas></div></div></div></div>
  <div class="col-lg-3 col-md-6"><div class="card h-100"><div class="card-header">Popular categories</div><div class="card-body"><?php if ($d['categories']): ?><div style="height:260px"><canvas data-chart="chCats" aria-label="Loans by category"></canvas></div><?php else: ?><p class="text-muted small">No loans yet.</p><?php endif; ?></div></div></div>
</div>
<script type="application/json" id="chTrend"><?= $j($trend) ?></script>
<script type="application/json" id="chCopies"><?= $j($copies) ?></script>
<script type="application/json" id="chCats"><?= $j($cats) ?></script>

<div class="row g-4">
  <div class="col-xl-8">
    <div class="card mb-4"><div class="card-header d-flex justify-content-between"><span>Recent transactions</span><a class="small fw-normal" href="/admin/loans?status=all">All loans</a></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Borrower</th><th>Title</th><th>Out</th><th>Due / returned</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($d['recent_tx'] as $t): ?>
        <tr><td class="small"><?= e($t['first_name'] . ' ' . $t['last_name']) ?><div class="text-muted"><?= e($t['student_no']) ?></div></td><td class="small"><?= e($t['title']) ?></td>
          <td class="small"><?= e(fmt_date($t['checked_out_at'])) ?></td><td class="small"><?= e(fmt_date($t['returned_at'] ?: $t['due_at'])) ?></td><td><?= status_badge($t['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$d['recent_tx']): ?><tr><td colspan="5" class="text-muted small">No transactions yet.</td></tr><?php endif; ?>
      </tbody></table></div></div>
    <div class="row g-4">
      <div class="col-md-6"><div class="card h-100"><div class="card-header">Most borrowed</div><ol class="list-group list-group-flush list-group-numbered small">
        <?php foreach ($d['top_books'] as $t): ?><li class="list-group-item d-flex justify-content-between"><a class="me-auto ms-2 text-truncate" href="/admin/books/<?= (int) $t['id'] ?>"><?= e($t['title']) ?></a><span class="badge text-bg-light"><?= (int) $t['n'] ?></span></li><?php endforeach; ?>
        <?php if (!$d['top_books']): ?><li class="list-group-item text-muted">No data yet.</li><?php endif; ?></ol></div></div>
      <div class="col-md-6"><div class="card h-100"><div class="card-header">High demand / low availability</div><ul class="list-group list-group-flush small">
        <?php foreach ($d['low_availability'] as $t): ?><li class="list-group-item d-flex justify-content-between gap-2"><a class="text-truncate" href="/admin/books/<?= (int) $t['id'] ?>"><?= e($t['title']) ?></a><span class="text-nowrap"><?= (int) $t['avail'] ?>/<?= (int) $t['total'] ?> avail · <?= (int) $t['waiting'] ?> waiting</span></li><?php endforeach; ?>
        <?php if (!$d['low_availability']): ?><li class="list-group-item text-muted">All titles have copies available.</li><?php endif; ?></ul></div></div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="card mb-4"><div class="card-header d-flex justify-content-between"><span>Upcoming appointments</span><a class="small fw-normal" href="/admin/appointments">Calendar</a></div><ul class="list-group list-group-flush small">
      <?php foreach ($d['upcoming_appts'] as $a): ?><li class="list-group-item"><strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong> · <?= e($a['service']) ?><br><span class="text-muted"><?= e(fmt_datetime($a['start_at'])) ?> · <?= e($a['resource']) ?></span> <?= status_badge($a['status']) ?></li><?php endforeach; ?>
      <?php if (!$d['upcoming_appts']): ?><li class="list-group-item text-muted">None scheduled.</li><?php endif; ?></ul></div>
    <div class="card mb-4"><div class="card-header">Copies needing attention</div><ul class="list-group list-group-flush small">
      <?php foreach ($d['attention'] as $c): ?><li class="list-group-item d-flex justify-content-between gap-2"><a class="text-truncate" href="/admin/copies/<?= (int) $c['id'] ?>"><?= e($c['title']) ?> <span class="font-monospace text-muted"><?= e($c['barcode']) ?></span></a><?= status_badge($c['status']) ?></li><?php endforeach; ?>
      <?php if (!$d['attention']): ?><li class="list-group-item text-muted">Nothing to report.</li><?php endif; ?></ul></div>
    <div class="card"><div class="card-header d-flex justify-content-between"><span>New students</span><a class="small fw-normal" href="/admin/students">All</a></div><ul class="list-group list-group-flush small">
      <?php foreach ($d['recent_students'] as $s): ?><li class="list-group-item d-flex justify-content-between"><a href="/admin/students/<?= (int) $s['id'] ?>"><?= e($s['first_name'] . ' ' . $s['last_name']) ?></a><span><?= status_badge($s['status']) ?></span></li><?php endforeach; ?>
      <?php if (!$d['recent_students']): ?><li class="list-group-item text-muted">No students yet.</li><?php endif; ?></ul></div>
  </div>
</div>
