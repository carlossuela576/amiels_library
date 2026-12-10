<?php $this->layout('auth', ['title' => 'Forgot password']); ?>
<h1 class="h4 mb-1">Reset your password</h1>
<p class="text-muted small mb-4">Enter the e-mail address of your account. We'll send you a link to choose a new password.</p>
<form method="post" action="/forgot-password" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3"><label class="form-label" for="email">E-mail address</label>
    <input class="form-control<?= is_invalid('email') ?>" type="email" id="email" name="email" value="<?= old('email') ?>" required autofocus autocomplete="email"><?= field_error('email') ?></div>
  <button class="btn btn-primary w-100">Send reset link</button>
</form>
<p class="text-center small mt-3 mb-0"><a href="/login">Back to sign in</a></p>
