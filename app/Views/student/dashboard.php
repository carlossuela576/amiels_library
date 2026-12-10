<?php
$u = auth_user();
$this->layout('app', ['title' => 'Welcome, ' . $u['first_name']]);
$now = time();
?>
<?php $this->start('actions'); ?>
  <a class="btn btn-primary btn-sm" href="/catalog"><i class="bi bi-search me-1"></i>Browse books</a>
  <a class="btn btn-outline-primary btn-sm" href="/student/appointments/book"><i class="bi bi-calendar-plus me-1"></i>Book an appointment</a>
<?php $this->stop(); ?>

<?php if ($d['ready']): ?>
  <div class="alert alert-success d-flex gap-2 align-items-start"><i class="bi bi-bag-check-fill fs-5"></i><div>
    <strong>Ready for pickup at the circulation desk:</strong>
    <ul class="mb-0 ps-3"><?php foreach ($d['ready'] as $r): ?><li><?= e($r['title']) ?> — collect by <?= e(fmt_date($r['deadline'])) ?></li><?php endforeach; ?></ul>
  </div></div>
<?php endif; ?>
<?php if ($blockers && $u['status'] === 'active'): ?>
  <div class="alert alert-warning small"><strong>Borrowing is currently restricted:</strong> <?= e(implode(' ', $blockers)) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2"><?= $this->partial('stat', ['icon' => 'journal-bookmark', 'value' => $d['borrowed'] . ' / ' . $maxItems, 'label' => 'Borrowed / limit', 'href' => '/student/loans', 'color' => 'navy']) ?></div>
  <div class="col-6 col-md-4 col-xl-2"><?= $this->partial('stat', ['icon' => 'alarm', 'value' => $d['due_soon'], 'label' => 'Due soon', 'href' => '/student/loans', 'color' => 'gold']) ?></div>
  <div class="col-6 col-md-4 col-xl-2"><?= $this->partial('stat', ['icon' => 'exclamation-octagon', 'value' => $d['overdue'], 'label' => 'Overdue', 'href' => '/student/loans', 'color' => 'red']) ?></div>
  <div class="col-6 col-md-4 col-xl-2"><?= $this->partial('stat', ['icon' => 'inbox', 'value' => $d['pending'], 'label' => 'Active requests', 'href' => '/student/requests', 'color' => 'teal']) ?></div>
  <div class="col-6 col-md-4 col-xl-2"><?= $this->partial('stat', ['icon' => 'hourglass-split', 'value' => $d['holds'], 'label' => 'Reservations', 'href' => '/student/holds', 'color' => 'purple']) ?></div>
  <div class="col-6 col-md-4 col-xl-2"><?= $this->partial('stat', ['icon' => 'cash-coin', 'value' => money(\App\Core\Money::toDecimal($d['fines_cents'])), 'label' => 'Outstanding fines', 'href' => '/student/fines', 'color' => $d['fines_cents'] > 0 ? 'red' : 'green']) ?></div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between"><span>Books I have now</span><a class="small fw-normal" href="/student/loans">Manage</a></div>
      <?php if ($d['loans']): ?>
      <div class="table-responsive"><table class="table mb-0 align-middle">
        <thead><tr><th>Title</th><th>Due</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($d['loans'] as $l): $over = strtotime($l['due_at']) < $now; ?>
          <tr><td><a href="/catalog/<?= (int) $l['book_id'] ?>"><?= e($l['title']) ?></a><div class="small text-muted font-monospace"><?= e($l['barcode']) ?></div></td>
            <td class="<?= $over ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_date($l['due_at'])) ?></td><td><?= status_badge($over ? 'overdue' : 'borrowed') ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php else: ?><?= $this->partial('empty', ['icon' => 'journal', 'message' => 'You have no books on loan.', 'action' => ['Find a book', '/catalog']]) ?><?php endif; ?>
    </div>
    <div class="row g-4">
      <div class="col-md-6">
        <div class="card h-100"><div class="card-header">Recent borrowing activity</div>
          <ul class="list-group list-group-flush small">
            <?php foreach ($d['recent'] as $r): ?><li class="list-group-item d-flex justify-content-between gap-2"><span class="text-truncate"><?= e($r['title']) ?></span><span class="text-nowrap"><?= status_badge($r['status']) ?></span></li><?php endforeach; ?>
            <?php if (!$d['recent']): ?><li class="list-group-item text-muted">No activity yet.</li><?php endif; ?>
          </ul></div>
      </div>
      <div class="col-md-6">
        <div class="card h-100"><div class="card-header d-flex justify-content-between"><span>Upcoming appointments</span><a class="small fw-normal" href="/student/appointments">All</a></div>
          <ul class="list-group list-group-flush small">
            <?php foreach ($d['next_appts'] as $a): ?><li class="list-group-item"><strong><?= e($a['service']) ?></strong> · <?= e($a['resource']) ?><br><span class="text-muted"><?= e(fmt_datetime($a['start_at'])) ?></span> <?= status_badge($a['status']) ?></li><?php endforeach; ?>
            <?php if (!$d['next_appts']): ?><li class="list-group-item text-muted">None scheduled. <a href="/student/appointments/book">Book one</a></li><?php endif; ?>
          </ul></div>
      </div>
    </div>
    <?php if ($suggestions): ?>
      <h2 class="h5 serif mt-4 mb-3">Recommended for you</h2>
      <div class="row row-cols-3 row-cols-md-6 g-3"><?php foreach ($suggestions as $b): ?><div class="col"><?= $this->partial('book_card', ['b' => $b]) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <div class="col-lg-4">
    <div class="card mb-4"><div class="card-header">Quick actions</div>
      <div class="list-group list-group-flush">
        <a class="list-group-item list-group-item-action" href="/catalog"><i class="bi bi-search me-2"></i>Browse &amp; request books</a>
        <a class="list-group-item list-group-item-action" href="/student/loans"><i class="bi bi-arrow-repeat me-2"></i>Renew my books</a>
        <a class="list-group-item list-group-item-action" href="/student/holds"><i class="bi bi-hourglass-split me-2"></i>My reservations</a>
        <a class="list-group-item list-group-item-action" href="/student/appointments/book"><i class="bi bi-calendar-plus me-2"></i>Book an appointment</a>
        <a class="list-group-item list-group-item-action" href="/student/fines"><i class="bi bi-cash-coin me-2"></i>View my fines</a>
        <a class="list-group-item list-group-item-action" href="/student/records.pdf" target="_blank"><i class="bi bi-file-earmark-pdf me-2"></i>Download my records (PDF)</a>
      </div></div>
    <div class="card mb-4"><div class="card-header d-flex justify-content-between"><span>Notifications</span><a class="small fw-normal" href="/notifications">All</a></div>
      <div class="list-group list-group-flush">
        <?php foreach ($notes as $n): ?><a class="list-group-item list-group-item-action small notif-item<?= $n['read_at'] ? '' : ' unread' ?>" href="<?= e($n['link'] ?: '/notifications') ?>"><div class="fw-semibold"><?= e($n['title']) ?></div><div class="text-muted text-truncate"><?= e($n['message']) ?></div></a><?php endforeach; ?>
        <?php if (!$notes): ?><div class="list-group-item small text-muted">No notifications.</div><?php endif; ?>
      </div></div>
    <div class="card"><div class="card-header">Announcements</div>
      <div class="list-group list-group-flush">
        <?php foreach ($announcements as $a): ?><div class="list-group-item small"><div class="fw-semibold"><?= e($a['title']) ?></div><div class="text-muted"><?= e(mb_strimwidth($a['body'], 0, 140, '…')) ?></div></div><?php endforeach; ?>
        <?php if (!$announcements): ?><div class="list-group-item small text-muted">No announcements.</div><?php endif; ?>
      </div></div>
  </div>
</div>
