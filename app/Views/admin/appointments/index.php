<?php $this->layout('app', ['title' => 'Appointments', 'calendar' => $view === 'calendar', 'scripts' => $view === 'calendar' ? ['calendar.js'] : [], 'breadcrumbs' => ['Dashboard' => '/admin', 'Appointments' => null]]); $now = time(); ?>
<?php $this->start('actions'); ?>
  <div class="btn-group btn-group-sm">
    <a class="btn <?= $view === 'calendar' ? 'btn-dark' : 'btn-outline-dark' ?>" href="/admin/appointments"><i class="bi bi-calendar3 me-1"></i>Calendar</a>
    <a class="btn <?= $view === 'list' ? 'btn-dark' : 'btn-outline-dark' ?>" href="/admin/appointments?view=list"><i class="bi bi-list-ul me-1"></i>List<?= $pending ? ' <span class="badge text-bg-warning">' . $pending . '</span>' : '' ?></a>
  </div>
  <a class="btn btn-outline-secondary btn-sm" href="/admin/appointment-services"><i class="bi bi-gear me-1"></i>Services &amp; hours</a>
<?php $this->stop(); ?>
<?php if ($view === 'calendar'): ?>
  <div class="card"><div class="card-body"><div id="apptCalendar" data-feed="/admin/api/appointments" style="min-height:600px"></div></div></div>
  <p class="small text-muted mt-2"><span class="badge" style="background:#e9a23b">pending</span> <span class="badge" style="background:#2a9d8f">confirmed</span> <span class="badge" style="background:#1f3a5f">completed</span> <span class="badge" style="background:#9aa5b1">no-show</span> · blocked periods are shaded. Click an appointment to manage it in the list.</p>
<?php else: ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach (['upcoming' => 'Upcoming', 'pending' => 'Pending approval', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'no_show' => 'No-show', 'cancelled' => 'Cancelled', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $l): ?>
    <a class="btn btn-sm <?= $status === $k ? 'btn-dark' : 'btn-light' ?>" href="/admin/appointments?view=list&amp;status=<?= $k ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>When</th><th>Student</th><th>Service / resource</th><th>Purpose</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
    <?php foreach ($list->items as $a): $past = strtotime($a['start_at']) <= $now; ?>
      <tr id="appt-<?= (int) $a['id'] ?>">
        <td class="small text-nowrap"><?= e(fmt_date($a['start_at'], 'D, M j, Y')) ?><br><?= e(date('g:i A', strtotime($a['start_at'])) . '–' . date('g:i A', strtotime($a['end_at']))) ?></td>
        <td class="small"><a href="/admin/students/<?= (int) $a['user_id'] ?>"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></a><div class="font-monospace text-muted"><?= e($a['student_no']) ?></div></td>
        <td class="small"><?= e($a['service']) ?><div class="text-muted"><?= e($a['resource']) ?></div></td>
        <td class="small"><?= e($a['purpose'] ?: '—') ?><?= $a['cancel_reason'] ? '<div class="text-muted">' . e($a['cancel_reason']) . '</div>' : '' ?></td>
        <td><?= status_badge($a['status']) ?></td>
        <td class="text-end text-nowrap">
          <?php $act = function (string $to, string $label, string $cls, string $confirm = '', bool $reason = false) use ($a) { ?>
            <form class="d-inline" method="post" action="/admin/appointments/<?= (int) $a['id'] ?>/status"<?= $confirm ? ' data-confirm="' . e($confirm) . '"' : '' ?><?= $reason ? ' data-reason="Reason shown to the student" data-confirm-class="btn-danger"' : '' ?>><?= csrf_field() ?><input type="hidden" name="status" value="<?= $to ?>"><button class="btn btn-sm <?= $cls ?>"><?= $label ?></button></form>
          <?php }; ?>
          <?php if ($a['status'] === 'pending'): $act('confirmed', 'Confirm', 'btn-success'); $act('rejected', 'Reject', 'btn-outline-danger', 'Reject this appointment request?', true); endif; ?>
          <?php if ($a['status'] === 'confirmed' && $past): $act('completed', 'Completed', 'btn-outline-success'); $act('no_show', 'No-show', 'btn-outline-secondary', 'Mark the student as a no-show?'); endif; ?>
          <?php if (in_array($a['status'], ['pending', 'confirmed'], true) && !$past): $act('cancelled', 'Cancel', 'btn-outline-danger', 'Cancel this appointment?', true); endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'calendar', 'message' => 'No appointments in this view.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
<?php endif; ?>
