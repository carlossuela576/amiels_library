<?php $this->layout('app', ['title' => 'Login & activity log', 'breadcrumbs' => ['Dashboard' => '/admin', 'System' => '/admin/system', 'Activity' => null]]); ?>
<div class="row g-4">
  <div class="col-lg-8">
    <form class="d-flex gap-2 mb-3" method="get"><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Username, activity or IP address" aria-label="Search"><button class="btn btn-sm btn-primary">Search</button></form>
    <div class="card"><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>When</th><th>User</th><th>Activity</th><th>IP</th></tr></thead><tbody>
      <?php foreach ($list->items as $l): ?><tr><td class="small text-nowrap"><?= e(fmt_datetime($l['created_at'])) ?></td><td class="small"><?= e($l['username'] ?? '—') ?> <span class="text-muted"><?= e($l['role'] ?? '') ?></span></td>
        <td class="small"><?= e(label($l['activity'])) ?><?= $l['details'] ? ' <span class="text-muted">' . e($l['details']) . '</span>' : '' ?></td><td class="small text-muted"><?= e((string) $l['ip_address']) ?></td></tr><?php endforeach; ?>
      <?php if (!$list->items): ?><tr><td colspan="4" class="small text-muted p-3">No activity.</td></tr><?php endif; ?>
    </tbody></table></div></div>
    <?= $this->partial('pagination', ['p' => $list]) ?>
  </div>
  <div class="col-lg-4"><div class="card"><div class="card-header">Failed sign-ins (24 h)</div><ul class="list-group list-group-flush small">
    <?php foreach ($failed as $f): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($f['identifier']) ?><br><span class="text-muted"><?= e($f['ip_address']) ?></span></span><span class="text-end"><strong><?= (int) $f['n'] ?></strong><br><span class="text-muted"><?= e(time_ago($f['last'])) ?></span></span></li><?php endforeach; ?>
    <?php if (!$failed): ?><li class="list-group-item text-muted">None.</li><?php endif; ?></ul></div></div>
</div>
