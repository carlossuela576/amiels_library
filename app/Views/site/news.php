<?php $this->layout('public', ['title' => 'News & announcements']); ?>
<div class="container mt-4" style="max-width:860px">
  <h1 class="h2 serif mb-4">News &amp; announcements</h1>
  <?php foreach ($items as $a): ?>
    <article class="card mb-3"><div class="card-body">
      <div class="d-flex gap-2 align-items-center mb-1">
        <?php if ($a['is_pinned']): ?><i class="bi bi-pin-angle-fill text-gold"></i><?php endif; ?>
        <span class="badge text-bg-light border"><?= e(ucfirst($a['type'])) ?></span>
        <small class="text-muted"><?= e(fmt_date($a['publish_at'] ?? $a['created_at'])) ?></small>
      </div>
      <h2 class="h5 serif"><?= e($a['title']) ?></h2>
      <div><?= nl2br(e($a['body'])) ?></div>
    </div></article>
  <?php endforeach; ?>
  <?php if (!$items): ?><?= $this->partial('empty', ['icon' => 'megaphone', 'message' => 'No announcements yet.']) ?><?php endif; ?>
</div>
