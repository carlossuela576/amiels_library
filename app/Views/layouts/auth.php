<!doctype html>
<html lang="en">
<head><?= $this->partial('head', ['title' => $title ?? '']) ?></head>
<body>
<div class="auth-wrap">
  <div class="auth-card<?= !empty($wide) ? ' wide' : '' ?>">
    <div class="text-center mb-4">
      <a href="/" class="d-inline-flex align-items-center gap-2 text-decoration-none">
        <img src="/assets/img/logo.svg" width="44" height="44" alt="">
        <span class="serif fs-4 text-dark"><?= e(setting('library_name')) ?></span>
      </a>
      <div class="text-muted small mt-1"><?= e(setting('institution_name')) ?></div>
    </div>
    <div class="card shadow-sm"><div class="card-body p-4"><?= $content ?></div></div>
    <div class="text-center small mt-3"><a href="/">&larr; Back to the library website</a></div>
  </div>
</div>
<?= $this->partial('scripts', []) ?>
</body>
</html>
