<?php $this->layout('auth', ['title' => 'Choose a new password']); ?>
<h1 class="h4 mb-1">Choose a new password</h1>
<p class="text-muted small mb-4">At least <?= (int) setting('password_min_length', 8) ?> characters including letters and numbers.</p>
<form method="post" action="/reset-password" novalidate>
  <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
  <div class="mb-3"><label class="form-label" for="password">New password</label><?= $this->partial('password', ['name' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?></div>
  <div class="mb-3"><label class="form-label" for="password_confirmation">Confirm new password</label><?= $this->partial('password', ['name' => 'password_confirmation', 'autocomplete' => 'new-password', 'required' => true]) ?></div>
  <button class="btn btn-primary w-100">Save new password</button>
</form>
