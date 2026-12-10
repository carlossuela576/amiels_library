<?php $this->layout('app', ['title' => 'Notifications', 'breadcrumbs' => ['Notifications' => null]]); ?>
<?php $this->start('actions'); ?>
  <form method="post" action="/notifications/read"><?= csrf_field() ?><button class="btn btn-outline-primary btn-sm"><i class="bi bi-check2-all me-1"></i>Mark all as read</button></form>
<?php $this->stop(); ?>
<ul class="nav nav-pills mb-3">
  <li class="nav-item"><a class="nav-link<?= $filter !== 'unread' ? ' active' : '' ?>" href="/notifications">All</a></li>
  <li class="nav-item"><a class="nav-link<?= $filter === 'unread' ? ' active' : '' ?>" href="/notifications?filter=unread">Unread</a></li>
</ul>
<div class="card">
  <div class="list-group list-group-flush">
    <?php foreach ($page->items as $n): ?>
      <div class="list-group-item notif-item<?= $n['read_at'] ? '' : ' unread' ?>">
        <div class="d-flex justify-content-between gap-3">
          <div class="min-w-0">
            <div class="fw-semibold"><?= e($n['title']) ?> <span class="badge text-bg-light border ms-1"><?= e(label($n['type'])) ?></span></div>
            <div class="small"><?= e($n['message']) ?></div>
            <div class="small text-muted"><?= e(fmt_datetime($n['created_at'])) ?><?= $n['emailed_at'] ? ' · e-mailed' : '' ?></div>
          </div>
          <div class="d-flex gap-1 align-items-start">
            <?php if ($n['link']): ?><a class="btn btn-sm btn-light" href="<?= e($n['link']) ?>">Open</a><?php endif; ?>
            <?php if (!$n['read_at']): ?><form method="post" action="/notifications/read"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button class="btn btn-sm btn-light" title="Mark read"><i class="bi bi-check2"></i></button></form><?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (!$page->items): ?><?= $this->partial('empty', ['icon' => 'bell', 'message' => 'No notifications.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $page]) ?>
