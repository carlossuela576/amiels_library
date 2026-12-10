<?php $this->layout('app', ['title' => 'My profile', 'breadcrumbs' => ['Dashboard' => '/admin', 'Profile' => null]]); ?>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card mb-4"><div class="card-header">Account</div><div class="card-body">
      <dl class="row small">
        <dt class="col-sm-4 text-muted fw-normal">Username</dt><dd class="col-sm-8"><?= e($p['username']) ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">E-mail</dt><dd class="col-sm-8"><?= e($p['email']) ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Employee no.</dt><dd class="col-sm-8"><?= e($p['employee_no'] ?? '—') ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Role</dt><dd class="col-sm-8"><?= (int) $p['is_admin'] ? 'Administrator' : 'Librarian' ?><?= $p['position'] ? ' · ' . e($p['position']) : '' ?></dd>
        <dt class="col-sm-4 text-muted fw-normal">Last login</dt><dd class="col-sm-8"><?= e(fmt_datetime($p['last_login_at'])) ?></dd>
      </dl>
      <form method="post" action="/admin/profile" class="row g-3" novalidate><?= csrf_field() ?>
        <div class="col-md-4"><label class="form-label" for="first_name">First name</label><input class="form-control<?= is_invalid('first_name') ?>" id="first_name" name="first_name" value="<?= old('first_name', $p['first_name']) ?>" required maxlength="80"><?= field_error('first_name') ?></div>
        <div class="col-md-4"><label class="form-label" for="middle_name">Middle name</label><input class="form-control" id="middle_name" name="middle_name" value="<?= old('middle_name', $p['middle_name']) ?>" maxlength="80"></div>
        <div class="col-md-4"><label class="form-label" for="last_name">Last name</label><input class="form-control<?= is_invalid('last_name') ?>" id="last_name" name="last_name" value="<?= old('last_name', $p['last_name']) ?>" required maxlength="80"><?= field_error('last_name') ?></div>
        <div class="col-md-6"><label class="form-label" for="contact_number">Contact number</label><input class="form-control<?= is_invalid('contact_number') ?>" id="contact_number" name="contact_number" value="<?= old('contact_number', $p['contact_number']) ?>"><?= field_error('contact_number') ?></div>
        <div class="col-12"><button class="btn btn-primary">Save</button></div>
      </form>
    </div></div>
    <div class="card"><div class="card-header">My recent actions</div><ul class="list-group list-group-flush small">
      <?php foreach ($activity as $a): ?><li class="list-group-item d-flex justify-content-between gap-2"><span><?= e($a['summary']) ?></span><span class="text-muted text-nowrap"><?= e(fmt_datetime($a['created_at'])) ?></span></li><?php endforeach; ?>
      <?php if (!$activity): ?><li class="list-group-item text-muted">No actions recorded.</li><?php endif; ?></ul></div>
  </div>
  <div class="col-lg-5">
    <div class="card"><div class="card-header">Change password</div><div class="card-body">
      <form method="post" action="/admin/profile/password" novalidate><?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="current_password">Current password</label><?= $this->partial('password', ['name' => 'current_password', 'required' => true]) ?></div>
        <div class="mb-3"><label class="form-label" for="password">New password</label><?= $this->partial('password', ['name' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?></div>
        <div class="mb-3"><label class="form-label" for="password_confirmation">Confirm new password</label><?= $this->partial('password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password', 'required' => true]) ?></div>
        <button class="btn btn-primary">Change password</button>
      </form>
    </div></div>
  </div>
</div>
