<?php
/** @var string $content */
$u = auth_user();
$footerPages = \App\Core\Database::get()->fetchAll('SELECT slug, title FROM content_pages WHERE is_published = 1 AND show_in_footer = 1 ORDER BY id');
?>
<!doctype html>
<html lang="en">
<head><?= $this->partial('head', ['title' => $title ?? '']) ?></head>
<body class="d-flex flex-column min-vh-100">
<a class="visually-hidden-focusable p-2" href="#main">Skip to content</a>
<nav class="navbar navbar-expand-lg navbar-dark site-nav">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2" href="/"><img src="/assets/img/logo.svg" width="32" height="32" alt=""> <?= e(setting('library_name')) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav" aria-controls="siteNav" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="siteNav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link<?= nav_active('/', true) ?>" href="/">Home</a></li>
        <li class="nav-item"><a class="nav-link<?= nav_active('/catalog') ?>" href="/catalog">Catalogue</a></li>
        <li class="nav-item"><a class="nav-link<?= nav_active('/news') ?>" href="/news">News</a></li>
        <li class="nav-item"><a class="nav-link<?= nav_active('/page/borrowing-guidelines') ?>" href="/page/borrowing-guidelines">How to borrow</a></li>
        <li class="nav-item"><a class="nav-link<?= nav_active('/faq') ?>" href="/faq">FAQ</a></li>
        <li class="nav-item"><a class="nav-link<?= nav_active('/page/about') ?>" href="/page/about">About</a></li>
      </ul>
      <div class="d-flex gap-2">
        <?php if ($u): ?>
          <a class="btn btn-sm btn-accent" href="<?= $u['role'] === 'staff' ? '/admin' : '/student' ?>"><i class="bi bi-speedometer2 me-1"></i>My dashboard</a>
        <?php else: ?>
          <a class="btn btn-sm btn-outline-light" href="/login">Sign in</a>
          <?php if (setting('registration_enabled', true)): ?><a class="btn btn-sm btn-accent" href="/register">Register</a><?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>
<main id="main" class="flex-grow-1"><?= $content ?></main>
<footer class="footer py-4 mt-5">
  <div class="container">
    <div class="row g-4">
      <div class="col-md-5">
        <div class="d-flex align-items-center gap-2 mb-2"><img src="/assets/img/logo.svg" width="28" height="28" alt=""><strong class="text-white serif"><?= e(setting('library_name')) ?></strong></div>
        <div class="small"><?= e(setting('institution_name')) ?><br><?= e(setting('library_address')) ?><br><?= e(setting('library_phone')) ?> · <?= e(setting('library_email')) ?></div>
      </div>
      <div class="col-md-3 small">
        <div class="text-white fw-semibold mb-2">Hours</div>
        <?= nl2br(e(setting('operating_hours'))) ?>
      </div>
      <div class="col-md-4 small">
        <div class="text-white fw-semibold mb-2">Information</div>
        <ul class="list-unstyled mb-0">
          <?php foreach ($footerPages as $p): ?><li><a href="/page/<?= e($p['slug']) ?>"><?= e($p['title']) ?></a></li><?php endforeach; ?>
          <li><a href="/faq">Frequently Asked Questions</a></li>
        </ul>
      </div>
    </div>
    <hr class="border-secondary">
    <div class="small">&copy; <?= date('Y') ?> <?= e(setting('library_name')) ?>. All rights reserved.</div>
  </div>
</footer>
<?= $this->partial('scripts', ['charts' => $charts ?? false, 'scripts' => $scripts ?? []]) ?>
</body>
</html>
