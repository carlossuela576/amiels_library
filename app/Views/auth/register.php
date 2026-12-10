<?php $this->layout('auth', ['title' => 'Create an account', 'wide' => true]); ?>
<h1 class="h4 mb-1">Create a student account</h1>
<p class="text-muted small mb-4">Fields marked <span class="text-danger">*</span> are required.
<?= setting('require_admin_approval', false) ? ' New accounts are reviewed by a librarian before you can borrow.' : '' ?></p>
<form method="post" action="/register" novalidate>
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label" for="student_no">Student ID <span class="text-danger">*</span></label>
      <input class="form-control<?= is_invalid('student_no') ?>" id="student_no" name="student_no" value="<?= old('student_no') ?>" required maxlength="30" placeholder="e.g. 2024-00123"><?= field_error('student_no') ?></div>
    <div class="col-md-8"></div>
    <div class="col-md-4"><label class="form-label" for="first_name">First name <span class="text-danger">*</span></label>
      <input class="form-control<?= is_invalid('first_name') ?>" id="first_name" name="first_name" value="<?= old('first_name') ?>" required maxlength="80" autocomplete="given-name"><?= field_error('first_name') ?></div>
    <div class="col-md-4"><label class="form-label" for="middle_name">Middle name</label>
      <input class="form-control<?= is_invalid('middle_name') ?>" id="middle_name" name="middle_name" value="<?= old('middle_name') ?>" maxlength="80" autocomplete="additional-name"><?= field_error('middle_name') ?></div>
    <div class="col-md-4"><label class="form-label" for="last_name">Last name <span class="text-danger">*</span></label>
      <input class="form-control<?= is_invalid('last_name') ?>" id="last_name" name="last_name" value="<?= old('last_name') ?>" required maxlength="80" autocomplete="family-name"><?= field_error('last_name') ?></div>
    <div class="col-md-6"><label class="form-label" for="email">E-mail address <span class="text-danger">*</span></label>
      <input class="form-control<?= is_invalid('email') ?>" type="email" id="email" name="email" value="<?= old('email') ?>" required maxlength="190" autocomplete="email"><?= field_error('email') ?></div>
    <div class="col-md-6"><label class="form-label" for="contact_number">Contact number</label>
      <input class="form-control<?= is_invalid('contact_number') ?>" id="contact_number" name="contact_number" value="<?= old('contact_number') ?>" maxlength="30" autocomplete="tel" placeholder="09XX XXX XXXX"><?= field_error('contact_number') ?></div>
    <div class="col-md-5"><label class="form-label" for="department_id">Department / college</label>
      <select class="form-select<?= is_invalid('department_id') ?>" id="department_id" name="department_id"><option value="">— Select —</option>
        <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"<?= (string) old_raw('department_id') === (string) $d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
      </select><?= field_error('department_id') ?></div>
    <div class="col-md-5"><label class="form-label" for="course">Course / program</label>
      <input class="form-control<?= is_invalid('course') ?>" id="course" name="course" value="<?= old('course') ?>" maxlength="120"><?= field_error('course') ?></div>
    <div class="col-md-2"><label class="form-label" for="year_level">Year level</label>
      <select class="form-select<?= is_invalid('year_level') ?>" id="year_level" name="year_level"><option value="">—</option>
        <?php for ($y = 1; $y <= 6; $y++): ?><option value="<?= $y ?>"<?= (string) old_raw('year_level') === (string) $y ? ' selected' : '' ?>><?= $y ?></option><?php endfor; ?>
      </select><?= field_error('year_level') ?></div>
    <div class="col-12"><hr class="my-1"></div>
    <div class="col-md-4"><label class="form-label" for="username">Username <span class="text-danger">*</span></label>
      <input class="form-control<?= is_invalid('username') ?>" id="username" name="username" value="<?= old('username') ?>" required minlength="3" maxlength="50" autocomplete="username"><?= field_error('username') ?></div>
    <div class="col-md-4"><label class="form-label" for="password">Password <span class="text-danger">*</span></label>
      <?= $this->partial('password', ['name' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
      <div class="form-text">At least <?= (int) setting('password_min_length', 8) ?> characters with letters and numbers.</div></div>
    <div class="col-md-4"><label class="form-label" for="password_confirmation">Confirm password <span class="text-danger">*</span></label>
      <?= $this->partial('password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password', 'required' => true]) ?></div>
    <div class="col-12">
      <div class="form-check"><input class="form-check-input<?= is_invalid('agree') ?>" type="checkbox" id="agree" name="agree" value="1"<?= old_raw('agree') ? ' checked' : '' ?>>
        <label class="form-check-label small" for="agree">I have read the <a href="/page/privacy" target="_blank">Privacy Notice</a> and agree to the <a href="/page/policies" target="_blank">library policies</a>.</label><?= field_error('agree') ?></div>
    </div>
  </div>
  <button class="btn btn-primary w-100 mt-4" type="submit">Create account</button>
</form>
<p class="text-center small mt-3 mb-0">Already registered? <a href="/login">Sign in</a></p>
