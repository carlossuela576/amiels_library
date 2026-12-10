<?php $this->layout('auth', ['title' => 'Sign in']); ?>
<h1 class="h4 mb-1">Sign in</h1>
<p class="text-muted small mb-4">Students and library staff use the same sign-in page.</p>
<form method="post" action="/login" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3">
    <label class="form-label" for="login">Username or e-mail</label>
    <input class="form-control<?= is_invalid('login') ?>" id="login" name="login" value="<?= old('login') ?>" autocomplete="username" required autofocus maxlength="190">
    <?= field_error('login') ?>
  </div>
  <div class="mb-3">
    <div class="d-flex justify-content-between"><label class="form-label" for="password">Password</label><a class="small" href="/forgot-password">Forgot password?</a></div>
    <?= $this->partial('password', ['name' => 'password', 'required' => true]) ?>
  </div>
  <?php if (setting('remember_me_enabled', true)): ?>
  <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="remember" name="remember" value="1"><label class="form-check-label small" for="remember">Keep me signed in on this device</label></div>
  <?php endif; ?>
  <button class="btn btn-primary w-100" type="submit">Sign in</button>
</form>
<?php if (setting('registration_enabled', true)): ?>
<hr><p class="text-center small mb-0">New student? <a href="/register">Create an account</a></p>
<?php endif; ?>
