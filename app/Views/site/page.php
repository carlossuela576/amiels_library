<?php $this->layout('public', ['title' => $page['title']]); ?>
<div class="container mt-4" style="max-width:860px">
  <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="/">Home</a></li><li class="breadcrumb-item active"><?= e($page['title']) ?></li></ol></nav>
  <div class="card"><div class="card-body p-4 p-lg-5 cms-content">
    <h1 class="h2 serif mb-3"><?= e($page['title']) ?></h1>
    <?= \App\Core\Markdown::render($page['body']) ?>
    <div class="small text-muted mt-4">Last updated <?= e(fmt_date($page['updated_at'])) ?></div>
  </div></div>
</div>
