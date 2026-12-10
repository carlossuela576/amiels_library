<?php $this->layout('app', ['title' => 'Backup & restore', 'breadcrumbs' => ['Dashboard' => '/admin', 'System' => '/admin/system', 'Backups' => null]]); ?>
<?php $this->start('actions'); ?><form method="post" action="/admin/backups"><?= csrf_field() ?><button class="btn btn-primary btn-sm"><i class="bi bi-database-down me-1"></i>Create backup now</button></form><?php $this->stop(); ?>
<div class="row g-4">
  <div class="col-lg-7"><div class="card">
    <?php if ($rows): ?>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>File</th><th>Created</th><th class="text-end">Size</th><th class="text-end"></th></tr></thead><tbody>
      <?php foreach ($rows as $b): ?><tr><td class="font-monospace small"><?= e($b['name']) ?></td><td class="small"><?= e(date('M j, Y g:i A', $b['time'])) ?></td><td class="text-end small"><?= number_format($b['size'] / 1024, 1) ?> KB</td>
        <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="/admin/backups/download/<?= e($b['name']) ?>"><i class="bi bi-download"></i></a>
          <form class="d-inline" method="post" action="/admin/backups/delete/<?= e($b['name']) ?>" data-confirm="Delete backup <?= e($b['name']) ?>?" data-confirm-class="btn-danger" data-confirm-text="Delete"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><?= $this->partial('empty', ['icon' => 'database', 'message' => 'No backups yet.']) ?><?php endif; ?>
  </div>
  <p class="small text-muted mt-2">Backups are compressed SQL dumps stored in <code>storage/backups</code>, outside the public web folder. Copy them to another device regularly. Automatic daily backups can be enabled in Settings → Maintenance.</p></div>
  <div class="col-lg-5"><div class="card border-danger"><div class="card-header text-danger"><i class="bi bi-exclamation-octagon me-1"></i>Restore</div><div class="card-body">
    <p class="small">Restoring <strong>replaces all current data</strong> with the backup. A safety backup of the current data is taken automatically first. Everyone will be signed out.</p>
    <form method="post" action="/admin/backups/restore" enctype="multipart/form-data" autocomplete="off"><?= csrf_field() ?>
      <div class="mb-2"><label class="form-label small" for="name">Backup on server</label><select class="form-select form-select-sm" id="name" name="name"><option value="">—</option><?php foreach ($rows as $b): ?><option><?= e($b['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-2"><label class="form-label small" for="file">…or upload a backup (.sql.gz)</label><input type="file" class="form-control form-control-sm" id="file" name="file" accept=".gz"></div>
      <div class="mb-2"><label class="form-label small" for="password">Your password *</label><input type="password" class="form-control form-control-sm" id="password" name="password" required autocomplete="current-password"></div>
      <div class="mb-3"><label class="form-label small" for="confirm">Type <code>RESTORE</code> to confirm *</label><input class="form-control form-control-sm" id="confirm" name="confirm" required pattern="RESTORE"></div>
      <button class="btn btn-danger btn-sm">Restore database</button>
    </form>
  </div></div></div>
</div>
