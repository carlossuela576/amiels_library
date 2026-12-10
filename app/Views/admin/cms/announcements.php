<?php
$this->layout('app', ['title' => 'Announcements', 'breadcrumbs' => ['Dashboard' => '/admin', 'Announcements' => null]]);
$a = $edit ?? [];
$v = fn ($k, $d = '') => old($k, $a[$k] ?? $d);
$dt = fn ($x) => $x ? date('Y-m-d\TH:i', strtotime($x)) : '';
$now = time();
?>
<div class="row g-4">
  <div class="col-lg-7"><div class="card">
    <?php if ($rows): ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($rows as $r): $live = (int) $r['is_published'] && strtotime($r['publish_at']) <= $now && (!$r['expires_at'] || strtotime($r['expires_at']) > $now); ?>
        <li class="list-group-item">
          <div class="d-flex justify-content-between gap-2">
            <div><strong><?= (int) $r['is_pinned'] ? '<i class="bi bi-pin-angle-fill text-warning me-1"></i>' : '' ?><?= e($r['title']) ?></strong>
              <span class="badge text-bg-light"><?= e($r['type']) ?> · <?= e($r['audience']) ?></span>
              <?= $live ? '<span class="badge text-bg-success">live</span>' : '<span class="badge text-bg-secondary">' . ((int) $r['is_published'] ? (strtotime($r['publish_at']) > $now ? 'scheduled' : 'expired') : 'draft') . '</span>' ?></div>
            <div class="text-nowrap"><a class="btn btn-sm btn-light" href="/admin/announcements?edit=<?= (int) $r['id'] ?>">Edit</a>
              <form class="d-inline" method="post" action="/admin/announcements/<?= (int) $r['id'] ?>/delete" data-confirm="Delete this announcement?" data-confirm-class="btn-danger" data-confirm-text="Delete"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form></div>
          </div>
          <div class="small text-muted"><?= e(mb_strimwidth($r['body'], 0, 180, '…')) ?></div>
          <div class="small text-muted">From <?= e(fmt_datetime($r['publish_at'])) ?><?= $r['expires_at'] ? ' until ' . e(fmt_datetime($r['expires_at'])) : '' ?> · <?= e($r['username'] ?? '') ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><?= $this->partial('empty', ['icon' => 'megaphone', 'message' => 'No announcements yet.']) ?><?php endif; ?>
  </div></div>
  <div class="col-lg-5"><div class="card"><div class="card-header"><?= $edit ? 'Edit announcement' : 'New announcement' ?></div><div class="card-body">
    <form method="post" action="/admin/announcements" novalidate><?= csrf_field() ?><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
      <div class="mb-2"><label class="form-label small" for="title">Title *</label><input class="form-control<?= is_invalid('title') ?>" id="title" name="title" value="<?= $v('title') ?>" required maxlength="200"><?= field_error('title') ?></div>
      <div class="mb-2"><label class="form-label small" for="body">Message *</label><textarea class="form-control<?= is_invalid('body') ?>" id="body" name="body" rows="5" required><?= $v('body') ?></textarea><?= field_error('body') ?></div>
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label small" for="type">Type</label><select class="form-select form-select-sm" id="type" name="type"><?php foreach (['announcement' => 'Announcement', 'news' => 'News'] as $k => $l): ?><option value="<?= $k ?>"<?= $v('type', 'announcement') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="audience">Audience</label><select class="form-select form-select-sm" id="audience" name="audience"><?php foreach (['public' => 'Everyone (public site)', 'students' => 'Students only', 'staff' => 'Staff only'] as $k => $l): ?><option value="<?= $k ?>"<?= $v('audience', 'public') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small" for="publish_at">Publish from</label><input type="datetime-local" class="form-control form-control-sm" id="publish_at" name="publish_at" value="<?= e($dt($a['publish_at'] ?? null)) ?>"></div>
        <div class="col-6"><label class="form-label small" for="expires_at">Expires</label><input type="datetime-local" class="form-control form-control-sm" id="expires_at" name="expires_at" value="<?= e($dt($a['expires_at'] ?? null)) ?>"></div>
      </div>
      <div class="form-check"><input class="form-check-input" type="checkbox" id="is_published" name="is_published" value="1"<?= !$edit || (int) $edit['is_published'] ? ' checked' : '' ?>><label class="form-check-label small" for="is_published">Published</label></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_pinned" name="is_pinned" value="1"<?= $edit && (int) $edit['is_pinned'] ? ' checked' : '' ?>><label class="form-check-label small" for="is_pinned">Pin to top</label></div>
      <button class="btn btn-primary btn-sm">Save</button><?php if ($edit): ?> <a class="btn btn-light btn-sm" href="/admin/announcements">Cancel</a><?php endif; ?>
    </form>
  </div></div></div>
</div>
