<?php
$this->layout('app', ['title' => 'Appointment services', 'breadcrumbs' => ['Dashboard' => '/admin', 'Appointments' => '/admin/appointments', 'Services & hours' => null]]);
$days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$dis = $canEdit ? '' : ' disabled';
?>
<?php if (!$canEdit): ?><div class="alert alert-light border small">Only administrators can change services, hours and resources. Librarians can block periods below.</div><?php endif; ?>
<div class="row g-4">
  <div class="col-xl-8">
    <?php foreach ($services as $s): ?>
    <div class="card mb-4"><div class="card-header d-flex justify-content-between"><span><?= e($s['name']) ?></span><?= (int) $s['is_active'] ? status_badge('active') : '<span class="badge text-bg-secondary">inactive</span>' ?></div><div class="card-body">
      <form method="post" action="/admin/appointment-services" class="row g-2 mb-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
        <div class="col-md-6"><label class="form-label small">Name</label><input class="form-control form-control-sm" name="name" value="<?= e($s['name']) ?>" required<?= $dis ?>></div>
        <div class="col-4 col-md-2"><label class="form-label small">Minutes</label><input type="number" class="form-control form-control-sm" name="duration_minutes" value="<?= (int) $s['duration_minutes'] ?>" min="10" max="480"<?= $dis ?>></div>
        <div class="col-4 col-md-2"><label class="form-label small">Days ahead</label><input type="number" class="form-control form-control-sm" name="max_days_ahead" value="<?= (int) $s['max_days_ahead'] ?>" min="1"<?= $dis ?>></div>
        <div class="col-4 col-md-2"><label class="form-label small">Cancel ≥ h</label><input type="number" class="form-control form-control-sm" name="cancel_hours_before" value="<?= (int) $s['cancel_hours_before'] ?>" min="0"<?= $dis ?>></div>
        <div class="col-12"><label class="form-label small">Description</label><input class="form-control form-control-sm" name="description" value="<?= e($s['description']) ?>"<?= $dis ?>></div>
        <div class="col-auto form-check ms-1"><input class="form-check-input" type="checkbox" name="requires_approval" value="1" id="ra<?= (int) $s['id'] ?>"<?= (int) $s['requires_approval'] ? ' checked' : '' ?><?= $dis ?>><label class="form-check-label small" for="ra<?= (int) $s['id'] ?>">Requires approval</label></div>
        <div class="col-auto form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="ia<?= (int) $s['id'] ?>"<?= (int) $s['is_active'] ? ' checked' : '' ?><?= $dis ?>><label class="form-check-label small" for="ia<?= (int) $s['id'] ?>">Active</label></div>
        <?php if ($canEdit): ?><div class="col-auto ms-auto"><button class="btn btn-sm btn-primary">Save service</button></div><?php endif; ?>
      </form>
      <div class="row g-4">
        <div class="col-md-7">
          <h3 class="h6">Weekly hours</h3>
          <form method="post" action="/admin/appointment-services/<?= (int) $s['id'] ?>/schedules"><?= csrf_field() ?>
            <?php $rows = $s['schedules']; for ($i = 0; $i < count($rows) + ($canEdit ? 2 : 0); $i++): $r = $rows[$i] ?? null; ?>
              <div class="d-flex gap-1 mb-1">
                <select class="form-select form-select-sm" name="day[]" aria-label="Weekday"<?= $dis ?>><option value="">—</option><?php foreach ($days as $k => $d): ?><option value="<?= $k ?>"<?= $r && (int) $r['weekday'] === $k ? ' selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select>
                <input type="time" class="form-control form-control-sm" name="start[]" value="<?= $r ? e(substr($r['start_time'], 0, 5)) : '' ?>" aria-label="From"<?= $dis ?>>
                <input type="time" class="form-control form-control-sm" name="end[]" value="<?= $r ? e(substr($r['end_time'], 0, 5)) : '' ?>" aria-label="To"<?= $dis ?>>
              </div>
            <?php endfor; ?>
            <?php if ($canEdit): ?><button class="btn btn-sm btn-outline-primary mt-1">Save hours</button><span class="form-text ms-2">Clear the weekday to remove a row.</span><?php endif; ?>
          </form>
        </div>
        <div class="col-md-5">
          <h3 class="h6">Resources</h3>
          <ul class="list-group list-group-flush small mb-2">
            <?php foreach ($s['resources'] as $r): ?><li class="list-group-item px-0 d-flex justify-content-between"><span><?= e($r['name']) ?> <span class="text-muted"><?= (int) $r['is_exclusive'] ? '(1-to-1)' : '(capacity ' . (int) $r['capacity'] . ')' ?></span></span><?= (int) $r['is_active'] ? '' : '<span class="badge text-bg-secondary">inactive</span>' ?></li><?php endforeach; ?>
          </ul>
          <?php if ($canEdit): ?>
          <form method="post" action="/admin/appointment-services/<?= (int) $s['id'] ?>/resources" class="row g-1"><?= csrf_field() ?>
            <div class="col-7"><input class="form-control form-control-sm" name="name" placeholder="New resource (e.g. Room 2)" required aria-label="Resource name"></div>
            <div class="col-5"><input type="number" class="form-control form-control-sm" name="capacity" value="1" min="1" aria-label="Capacity"></div>
            <div class="col-12 d-flex gap-3"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_exclusive" value="1" id="ex<?= (int) $s['id'] ?>" checked><label class="form-check-label small" for="ex<?= (int) $s['id'] ?>">One booking at a time</label></div><input type="hidden" name="is_active" value="1"><button class="btn btn-sm btn-outline-primary ms-auto">Add</button></div>
          </form>
          <?php endif; ?>
        </div>
      </div>
    </div></div>
    <?php endforeach; ?>
    <?php if ($canEdit): ?>
    <div class="card"><div class="card-header">New service</div><div class="card-body">
      <form method="post" action="/admin/appointment-services" class="row g-2"><?= csrf_field() ?>
        <div class="col-md-6"><input class="form-control form-control-sm" name="name" placeholder="Service name" required aria-label="Service name"></div>
        <div class="col-4 col-md-2"><input type="number" class="form-control form-control-sm" name="duration_minutes" value="30" aria-label="Minutes"></div>
        <div class="col-4 col-md-2"><input type="number" class="form-control form-control-sm" name="max_days_ahead" value="30" aria-label="Days ahead"></div>
        <div class="col-4 col-md-2"><input type="number" class="form-control form-control-sm" name="cancel_hours_before" value="2" aria-label="Cancel hours before"></div>
        <input type="hidden" name="is_active" value="1">
        <div class="col-12"><button class="btn btn-sm btn-primary">Create service</button> <span class="form-text">Then add its weekly hours and at least one resource.</span></div>
      </form>
    </div></div>
    <?php endif; ?>
  </div>
  <div class="col-xl-4">
    <div class="card"><div class="card-header">Block a period</div><div class="card-body">
      <form method="post" action="/admin/appointment-blackouts" data-confirm="Block this period? Any pending or confirmed appointments in it will be cancelled and the students notified." data-confirm-class="btn-danger" data-confirm-text="Block period"><?= csrf_field() ?>
        <div class="mb-2"><label class="form-label small" for="bs">Service</label><select class="form-select form-select-sm" id="bs" name="service_id"><option value="">All services</option><?php foreach ($services as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label small" for="bfrom">From</label><input type="datetime-local" class="form-control form-control-sm" id="bfrom" name="start_at" required></div>
        <div class="mb-2"><label class="form-label small" for="bto">To</label><input type="datetime-local" class="form-control form-control-sm" id="bto" name="end_at" required></div>
        <div class="mb-2"><label class="form-label small" for="breason">Reason</label><input class="form-control form-control-sm" id="breason" name="reason" required placeholder="e.g. Staff training"></div>
        <button class="btn btn-sm btn-outline-danger">Block</button>
      </form>
    </div>
    <ul class="list-group list-group-flush small">
      <?php foreach ($blackouts as $b): ?><li class="list-group-item d-flex justify-content-between gap-2"><span><?= e(fmt_datetime($b['start_at'])) ?> – <?= e(fmt_datetime($b['end_at'])) ?><br><span class="text-muted"><?= e(($b['sname'] ?? 'All services') . ': ' . $b['reason']) ?></span></span>
        <form method="post" action="/admin/appointment-blackouts/<?= (int) $b['id'] ?>/delete" data-confirm="Remove this blocked period?"><?= csrf_field() ?><button class="btn btn-sm btn-light" aria-label="Remove"><i class="bi bi-x-lg"></i></button></form></li><?php endforeach; ?>
      <?php if (!$blackouts): ?><li class="list-group-item text-muted">No upcoming blocked periods.</li><?php endif; ?>
    </ul></div>
    <p class="small text-muted mt-2">Public holidays and closures from <a href="/admin/holidays">Holidays &amp; closures</a> also remove booking slots.</p>
  </div>
</div>
