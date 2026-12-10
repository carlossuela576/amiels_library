<?php
$isNew = $s === null;
$s ??= [];
$v = fn (string $k) => old($k, $s[$k] ?? '');
$this->layout('app', ['title' => $isNew ? 'Add staff account' : 'Edit ' . full_name($s),
    'breadcrumbs' => ['Dashboard' => '/admin', 'Librarians' => '/admin/librarians', ($isNew ? 'Add' : 'Edit') => null]]);
?>
<form method="post" action="<?= $isNew ? '/admin/librarians' : '/admin/librarians/' . (int) $s['id'] ?>" class="card" novalidate>
  <div class="card-body"><?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-md-3"><label class="form-label" for="employee_no">Employee no. *</label><input class="form-control<?= is_invalid('employee_no') ?>" id="employee_no" name="employee_no" value="<?= $v('employee_no') ?>" required maxlength="30"><?= field_error('employee_no') ?></div>
      <div class="col-md-3"><label class="form-label" for="first_name">First name *</label><input class="form-control<?= is_invalid('first_name') ?>" id="first_name" name="first_name" value="<?= $v('first_name') ?>" required><?= field_error('first_name') ?></div>
      <div class="col-md-3"><label class="form-label" for="middle_name">Middle name</label><input class="form-control" id="middle_name" name="middle_name" value="<?= $v('middle_name') ?>"></div>
      <div class="col-md-3"><label class="form-label" for="last_name">Last name *</label><input class="form-control<?= is_invalid('last_name') ?>" id="last_name" name="last_name" value="<?= $v('last_name') ?>" required><?= field_error('last_name') ?></div>
      <div class="col-md-4"><label class="form-label" for="email">E-mail *</label><input type="email" class="form-control<?= is_invalid('email') ?>" id="email" name="email" value="<?= $v('email') ?>" required><?= field_error('email') ?></div>
      <div class="col-md-4"><label class="form-label" for="username">Username *</label><input class="form-control<?= is_invalid('username') ?>" id="username" name="username" value="<?= $v('username') ?>" required><?= field_error('username') ?></div>
      <div class="col-md-4"><label class="form-label" for="contact_number">Contact number</label><input class="form-control<?= is_invalid('contact_number') ?>" id="contact_number" name="contact_number" value="<?= $v('contact_number') ?>"><?= field_error('contact_number') ?></div>
      <div class="col-md-6"><label class="form-label" for="position">Position</label><input class="form-control" id="position" name="position" value="<?= $v('position') ?>" placeholder="e.g. Circulation Librarian"></div>
      <div class="col-md-6"><label class="form-label" for="is_admin">Access level</label><select class="form-select" id="is_admin" name="is_admin">
        <option value="0"<?= (string) $v('is_admin') !== '1' ? ' selected' : '' ?>>Librarian — circulation, catalogue, students, fines, reports</option>
        <option value="1"<?= (string) $v('is_admin') === '1' ? ' selected' : '' ?>>Administrator — plus staff, settings, rules, backups</option></select></div>
      <?php if ($isNew): ?>
        <div class="col-12"><p class="small text-muted mb-0">Leave the password blank to e-mail a secure setup link instead.</p></div>
        <div class="col-md-6"><label class="form-label" for="password">Initial password</label><?= $this->partial('password', ['name' => 'password', 'autocomplete' => 'new-password']) ?></div>
        <div class="col-md-6"><label class="form-label" for="password_confirmation">Confirm password</label><?= $this->partial('password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password']) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-footer d-flex gap-2"><button class="btn btn-primary"><?= $isNew ? 'Create account' : 'Save changes' ?></button><a class="btn btn-light" href="/admin/librarians">Cancel</a></div>
</form>
