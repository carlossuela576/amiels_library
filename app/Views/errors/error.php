<?php
$u = auth_user();
$home = $u ? ($u['role'] === 'staff' ? '/admin' : '/student') : '/';
$this->layout('auth', ['title' => 'Error ' . $status]);
?>
<div class="text-center py-2">
  <div class="display-4 serif text-gold"><?= (int) $status ?></div>
  <h1 class="h5 mt-2"><?= e(match ((int) $status) { 403 => 'Access denied', 404 => 'Page not found', 419 => 'Session expired', 429 => 'Slow down', 405 => 'Not allowed', default => 'Something went wrong' }) ?></h1>
  <p class="text-muted"><?= e($message) ?></p>
  <a class="btn btn-primary" href="<?= e($home) ?>">Go to <?= $u ? 'my dashboard' : 'home page' ?></a>
</div>
