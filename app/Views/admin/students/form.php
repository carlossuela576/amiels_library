<?php
$isNew = $s === null;
$s ??= [];
$v = fn (string $k) => old($k, $s[$k] ?? '');
$this->layout('app', ['title' => $isNew ? 'Add student' : 'Edit ' . full_name($s),
    'breadcrumbs' => ['Dashboard' => '/admin', 'Students' => '/admin/students'] + ($isNew ? ['Add' => null] : [full_name($s) => '/admin/students/' . $s['id'], 'Edit' => null])]);
?>
<form method="post" action="<?= $isNew ? '/admin/students' : '/admin/students/' . (int) $s['id'] ?>" class="card" novalidate>
  <div class="card-body"><?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-md-3"><label class="form-label" for="student_no">Student ID *</label><input class="form-control<?= is_invalid('student_no') ?>" id="student_no" name="student_no" value="<?= $v('student_no') ?>" required maxlength="30"><?= field_error('student_no') ?></div>
      <div class="col-md-3"><label class="form-label" for="first_name">First name *</label><input class="form-control<?= is_invalid('first_name') ?>" id="first_name" name="first_name" value="<?= $v('first_name') ?>" required maxlength="80"><?= field_error('first_name') ?></div>
      <div class="col-md-3"><label class="form-label" for="middle_name">Middle name</label><input class="form-control" id="middle_name" name="middle_name" value="<?= $v('middle_name') ?>" maxlength="80"></div>
      <div class="col-md-3"><label class="form-label" for="last_name">Last name *</label><input class="form-control<?= is_invalid('last_name') ?>" id="last_name" name="last_name" value="<?= $v('last_name') ?>" required maxlength="80"><?= field_error('last_name') ?></div>
      <div class="col-md-4"><label class="form-label" for="email">E-mail *</label><input type="email" class="form-control<?= is_invalid('email') ?>" id="email" name="email" value="<?= $v('email') ?>" required maxlength="190"><?= field_error('email') ?></div>
      <div class="col-md-4"><label class="form-label" for="username">Username *</label><input class="form-control<?= is_invalid('username') ?>" id="username" name="username" value="<?= $v('username') ?>" required maxlength="50"><?= field_error('username') ?></div>
      <div class="col-md-4"><label class="form-label" for="contact_number">Contact number</label><input class="form-control<?= is_invalid('contact_number') ?>" id="contact_number" name="contact_number" value="<?= $v('contact_number') ?>" maxlength="30"><?= field_error('contact_number') ?></div>
      <div class="col-md-4"><label class="form-label" for="department_id">Department</label><select class="form-select" id="department_id" name="department_id"><option value="">—</option>
        <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"<?= (string) $v('department_id') === (string) $d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label" for="course">Course / program</label><input class="form-control" id="course" name="course" value="<?= $v('course') ?>" maxlength="120"></div>
      <div class="col-md-2"><label class="form-label" for="year_level">Year</label><select class="form-select" id="year_level" name="year_level"><option value="">—</option>
        <?php for ($y = 1; $y <= 6; $y++): ?><option<?= (string) $v('year_level') === (string) $y ? ' selected' : '' ?>><?= $y ?></option><?php endfor; ?></select></div>
      <div class="col-md-2"><label class="form-label" for="borrower_category_id">Borrower category *</label><select class="form-select<?= is_invalid('borrower_category_id') ?>" id="borrower_category_id" name="borrower_category_id" required>
        <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $v('borrower_category_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select><?= field_error('borrower_category_id') ?></div>
      <?php if ($isNew): ?>
        <div class="col-12"><hr><p class="small text-muted mb-2">Leave the password blank to e-mail the student a secure link to set their own password (recommended).</p></div>
        <div class="col-md-6"><label class="form-label" for="password">Initial password</label><?= $this->partial('password', ['name' => 'password', 'autocomplete' => 'new-password']) ?></div>
        <div class="col-md-6"><label class="form-label" for="password_confirmation">Confirm password</label><?= $this->partial('password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password']) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-footer d-flex gap-2"><button class="btn btn-primary"><?= $isNew ? 'Create student' : 'Save changes' ?></button><a class="btn btn-light" href="<?= $isNew ? '/admin/students' : '/admin/students/' . (int) $s['id'] ?>">Cancel</a></div>
</form>
