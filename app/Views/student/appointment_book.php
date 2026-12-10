<?php
$isRe = $reschedule !== null;
$this->layout('app', ['title' => $isRe ? 'Reschedule appointment' : 'Book an appointment', 'scripts' => ['appointments.js'],
    'breadcrumbs' => ['Dashboard' => '/student', 'Appointments' => '/student/appointments', ($isRe ? 'Reschedule' : 'Book') => null]]);
?>
<?php if ($blockers): ?><div class="alert alert-warning"><?= e(implode(' ', $blockers)) ?></div><?php endif; ?>
<?php if ($isRe): ?><div class="alert alert-info small">Current booking: <strong><?= e($reschedule['service']) ?></strong> on <?= e(fmt_datetime($reschedule['start_at'])) ?>. Pick a new time below — your current slot is released when you confirm.</div><?php endif; ?>
<div class="row g-4">
  <div class="col-lg-5">
    <div class="card"><div class="card-header">1. Choose a service</div>
      <div class="list-group list-group-flush" id="serviceList">
        <?php foreach ($services as $s): ?>
          <label class="list-group-item list-group-item-action d-flex gap-3">
            <input class="form-check-input mt-1" type="radio" name="service_pick" value="<?= (int) $s['id'] ?>" data-max-days="<?= (int) $s['max_days_ahead'] ?>"<?= $serviceId === (int) $s['id'] || (count($services) === 1) ? ' checked' : '' ?>>
            <span><strong><?= e($s['name']) ?></strong><br><span class="small text-muted"><?= e($s['description']) ?></span><br>
              <span class="small"><i class="bi bi-clock me-1"></i><?= (int) $s['duration_minutes'] ?> min · book up to <?= (int) $s['max_days_ahead'] ?> days ahead · cancel ≥ <?= (int) $s['cancel_hours_before'] ?>h before<?= (int) $s['requires_approval'] ? ' · <span class="text-warning">needs approval</span>' : '' ?></span></span>
          </label>
        <?php endforeach; ?>
        <?php if (!$services): ?><div class="list-group-item text-muted small">No services are available right now.</div><?php endif; ?>
      </div></div>
  </div>
  <div class="col-lg-7">
    <div class="card mb-3"><div class="card-header">2. Pick a date &amp; time</div>
      <div class="card-body">
        <label class="form-label small" for="apptDate">Date</label>
        <input type="date" class="form-control mb-3" id="apptDate" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
        <div id="slotBox" class="d-flex flex-wrap gap-2" aria-live="polite"><span class="text-muted small">Select a service and date.</span></div>
      </div></div>
    <form method="post" action="<?= $isRe ? '/student/appointments/' . (int) $reschedule['id'] . '/reschedule' : '/student/appointments' ?>" class="card" id="bookForm">
      <div class="card-header">3. Confirm</div>
      <div class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="service_id" id="fService">
        <input type="hidden" name="start_at" id="fStart">
        <div class="mb-2 small" id="fSummary">No slot selected.</div>
        <div class="mb-3" id="resourceWrap" hidden><label class="form-label small" for="fResource">Resource</label><select class="form-select form-select-sm" name="resource_id" id="fResource"></select></div>
        <?php if (!$isRe): ?><div class="mb-3"><label class="form-label small" for="purpose">Purpose (optional)</label><input class="form-control form-control-sm" name="purpose" id="purpose" maxlength="255" placeholder="e.g. Thesis literature search"></div><?php endif; ?>
        <button class="btn btn-primary" id="fSubmit" disabled><?= $isRe ? 'Confirm new time' : 'Book appointment' ?></button>
      </div>
    </form>
  </div>
</div>
