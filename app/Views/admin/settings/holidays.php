<?php
$this->layout('app', ['title' => 'Holidays & closures', 'breadcrumbs' => ['Dashboard' => '/admin', 'Holidays & closures' => null]]);
$names = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$today = \App\Core\Clock::today()->format('Y-m-d');
?>
<div class="row g-4">
  <div class="col-lg-8"><div class="card">
    <?php if ($rows): ?>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Closure</th><th>From</th><th>To</th><th>Days</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $h): $past = $h['end_date'] < $today; ?>
        <tr class="<?= $past ? 'text-muted' : '' ?>"><td><?= e($h['name']) ?></td><td><?= e(fmt_date($h['start_date'], 'D, M j, Y')) ?></td><td><?= e(fmt_date($h['end_date'], 'D, M j, Y')) ?></td>
          <td><?= (int) ((strtotime($h['end_date']) - strtotime($h['start_date'])) / 86400) + 1 ?></td>
          <td class="text-end"><form method="post" action="/admin/holidays/<?= (int) $h['id'] ?>/delete" data-confirm="Remove “<?= e($h['name']) ?>”?" data-confirm-class="btn-danger" data-confirm-text="Remove"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger" aria-label="Remove"><i class="bi bi-trash"></i></button></form></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><?= $this->partial('empty', ['icon' => 'calendar-x', 'message' => 'No closures recorded.']) ?><?php endif; ?>
  </div></div>
  <div class="col-lg-4">
    <div class="card mb-3"><div class="card-header">Add a closure</div><div class="card-body">
      <form method="post" action="/admin/holidays" novalidate><?= csrf_field() ?>
        <div class="mb-2"><label class="form-label small" for="name">Name *</label><input class="form-control form-control-sm<?= is_invalid('name') ?>" id="name" name="name" value="<?= old('name') ?>" required placeholder="e.g. Christmas break"><?= field_error('name') ?></div>
        <div class="row g-2 mb-3"><div class="col-6"><label class="form-label small" for="start_date">From *</label><input type="date" class="form-control form-control-sm<?= is_invalid('start_date') ?>" id="start_date" name="start_date" value="<?= old('start_date') ?>" required></div>
          <div class="col-6"><label class="form-label small" for="end_date">To</label><input type="date" class="form-control form-control-sm" id="end_date" name="end_date" value="<?= old('end_date') ?>"></div></div>
        <button class="btn btn-primary btn-sm">Add closure</button>
      </form>
    </div></div>
    <div class="card card-body small">
      <strong>Regular opening days</strong>
      <div><?= e(implode(', ', array_map(fn ($d) => $names[$d] ?? $d, $openDays))) ?></div>
      <p class="text-muted mb-0 mt-2">Due dates that fall on a closure or closed weekday move to the next open day. Closed days are not counted for overdue fines (configurable). Appointment slots are not offered on closures. <?= \App\Core\Auth::isAdmin() ? '<a href="/admin/settings?tab=circulation">Change opening days</a>' : '' ?></p>
    </div>
  </div>
</div>
