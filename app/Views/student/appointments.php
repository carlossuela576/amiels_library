<?php $this->layout('app', ['title' => 'My appointments', 'breadcrumbs' => ['Dashboard' => '/student', 'Appointments' => null]]); $now = time(); ?>
<?php $this->start('actions'); ?><?php if ($enabled): ?><a class="btn btn-primary btn-sm" href="/student/appointments/book"><i class="bi bi-calendar-plus me-1"></i>Book an appointment</a><?php endif; ?><?php $this->stop(); ?>
<?php if (!$enabled): ?><div class="alert alert-secondary">Appointment booking is currently unavailable.</div><?php endif; ?>
<div class="card">
  <?php if ($rows): ?>
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Service</th><th>When</th><th>Resource</th><th>Purpose</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
    <?php foreach ($rows as $a):
      $active = in_array($a['status'], ['pending', 'confirmed'], true) && strtotime($a['start_at']) > $now;
      $canChange = $active && strtotime($a['start_at']) - (int) $a['cancel_hours_before'] * 3600 > $now; ?>
      <tr>
        <td class="fw-semibold"><?= e($a['service']) ?></td>
        <td class="small text-nowrap"><?= e(fmt_date($a['start_at'], 'D, M j, Y')) ?><br><?= e(date('g:i A', strtotime($a['start_at'])) . ' – ' . date('g:i A', strtotime($a['end_at']))) ?></td>
        <td class="small"><?= e($a['resource']) ?></td>
        <td class="small"><?= e($a['purpose'] ?: '—') ?><?= $a['cancel_reason'] ? '<div class="text-muted">' . e($a['cancel_reason']) . '</div>' : '' ?></td>
        <td><?= status_badge($a['status']) ?></td>
        <td class="text-end text-nowrap">
          <?php if ($canChange): ?>
            <a class="btn btn-sm btn-light" href="/student/appointments/<?= (int) $a['id'] ?>/reschedule">Reschedule</a>
            <form class="d-inline" method="post" action="/student/appointments/<?= (int) $a['id'] ?>/cancel" data-confirm="Cancel this appointment?" data-confirm-class="btn-danger" data-confirm-text="Cancel appointment"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Cancel</button></form>
          <?php elseif ($active): ?><span class="small text-muted">Too late to change online</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'calendar', 'message' => 'You have no appointments.', 'action' => $enabled ? ['Book an appointment', '/student/appointments/book'] : null]) ?><?php endif; ?>
</div>
