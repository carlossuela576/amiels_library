<?php
use App\Services\NotificationService;
$this->layout('app', ['title' => 'My profile', 'breadcrumbs' => ['Dashboard' => '/student', 'Profile' => null]]);
?>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card mb-4"><div class="card-header">Account details</div><div class="card-body">
      <dl class="row small mb-3">
        <dt class="col-sm-4 text-muted fw-normal">Name</dt><dd class="col-sm-8"><?= e(full_name($p)) ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Student ID</dt><dd class="col-sm-8"><?= e($p['student_no']) ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Username</dt><dd class="col-sm-8"><?= e($p['username']) ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">E-mail</dt><dd class="col-sm-8"><?= e($p['email']) ?> <?= $p['email_verified_at'] ? '<span class="badge text-bg-success">verified</span>' : '<span class="badge text-bg-warning text-dark">not verified</span>' ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Borrower category</dt><dd class="col-sm-8"><?= e($p['category']) ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Account status</dt><dd class="col-sm-8"><?= status_badge($p['status']) ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Member since</dt><dd class="col-sm-8"><?= e(fmt_date($p['created_at'])) ?></dd>
      </dl>
      <p class="small text-muted">To change your name, student ID or e-mail address, please visit the circulation desk with your school ID.</p>
      <form method="post" action="/student/profile" class="row g-3" novalidate><?= csrf_field() ?>
        <div class="col-md-6"><label class="form-label" for="middle_name">Middle name</label><input class="form-control<?= is_invalid('middle_name') ?>" id="middle_name" name="middle_name" value="<?= old('middle_name', $p['middle_name']) ?>" maxlength="80"><?= field_error('middle_name') ?></div>
        <div class="col-md-6"><label class="form-label" for="contact_number">Contact number</label><input class="form-control<?= is_invalid('contact_number') ?>" id="contact_number" name="contact_number" value="<?= old('contact_number', $p['contact_number']) ?>" maxlength="30"><?= field_error('contact_number') ?></div>
        <div class="col-md-6"><label class="form-label" for="department_id">Department</label><select class="form-select" id="department_id" name="department_id"><option value="">—</option>
          <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"<?= (int) $p['department_id'] === (int) $d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label" for="course">Course</label><input class="form-control<?= is_invalid('course') ?>" id="course" name="course" value="<?= old('course', $p['course']) ?>" maxlength="120"></div>
        <div class="col-md-2"><label class="form-label" for="year_level">Year</label><select class="form-select" id="year_level" name="year_level"><option value="">—</option>
          <?php for ($y = 1; $y <= 6; $y++): ?><option<?= (int) $p['year_level'] === $y ? ' selected' : '' ?>><?= $y ?></option><?php endfor; ?></select></div>
        <div class="col-12"><button class="btn btn-primary">Save changes</button></div>
      </form>
    </div></div>
    <div class="card"><div class="card-header">Notification preferences</div><div class="card-body">
      <form method="post" action="/student/profile/preferences"><?= csrf_field() ?>
        <table class="table table-sm align-middle"><thead><tr><th>Type</th><th class="text-center">In-app</th><th class="text-center">E-mail</th></tr></thead><tbody>
        <?php foreach (NotificationService::TYPES as $t => $label): $pr = $prefs[$t] ?? ['in_app' => 1, 'email' => 1]; ?>
          <tr><td class="small"><?= e($label) ?></td>
            <td class="text-center"><input class="form-check-input" type="checkbox" name="in_app[<?= e($t) ?>]" value="1"<?= (int) $pr['in_app'] ? ' checked' : '' ?><?= $t === 'account' ? ' disabled checked' : '' ?> aria-label="In-app <?= e($label) ?>"></td>
            <td class="text-center"><input class="form-check-input" type="checkbox" name="email[<?= e($t) ?>]" value="1"<?= (int) $pr['email'] ? ' checked' : '' ?> aria-label="E-mail <?= e($label) ?>"></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <button class="btn btn-outline-primary btn-sm">Save preferences</button>
      </form>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-4"><div class="card-header">Change password</div><div class="card-body">
      <form method="post" action="/student/profile/password" novalidate><?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="current_password">Current password</label><?= $this->partial('password', ['name' => 'current_password', 'required' => true]) ?></div>
        <div class="mb-3"><label class="form-label" for="password">New password</label><?= $this->partial('password', ['name' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?></div>
        <div class="mb-3"><label class="form-label" for="password_confirmation">Confirm new password</label><?= $this->partial('password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password', 'required' => true]) ?></div>
        <button class="btn btn-primary">Change password</button>
      </form>
    </div></div>
    <div class="card"><div class="card-header">Recent account activity</div>
      <ul class="list-group list-group-flush small">
        <?php foreach ($activity as $a): ?><li class="list-group-item d-flex justify-content-between"><span><?= e(label($a['activity'])) ?><?= $a['details'] ? ' · ' . e($a['details']) : '' ?></span><span class="text-muted"><?= e(fmt_datetime($a['created_at'])) ?></span></li><?php endforeach; ?>
        <?php if (!$activity): ?><li class="list-group-item text-muted">No activity recorded.</li><?php endif; ?>
      </ul></div>
  </div>
</div>
