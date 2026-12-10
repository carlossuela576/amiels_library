<?php $this->layout('app', ['title' => 'System & automation', 'breadcrumbs' => ['Dashboard' => '/admin', 'System' => null]]); ?>
<?php $this->start('actions'); ?><a class="btn btn-outline-secondary btn-sm" href="/admin/activity">Login &amp; activity log</a> <a class="btn btn-outline-secondary btn-sm" href="/admin/backups">Backups</a><?php $this->stop(); ?>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card mb-4"><div class="card-header d-flex justify-content-between align-items-center"><span>Scheduled tasks</span>
      <form method="post" action="/admin/system/run" data-confirm="Run all scheduled tasks now? This is safe to repeat — tasks never double-charge or double-notify."><?= csrf_field() ?><input type="hidden" name="job" value="all"><button class="btn btn-sm btn-primary"><i class="bi bi-play-fill me-1"></i>Run all now</button></form></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Task</th><th>Last run</th><th>Result</th><th></th></tr></thead><tbody>
      <?php foreach ($jobs as $k => $desc): $l = $last[$k] ?? null; ?>
        <tr><td class="small"><strong><?= e($k) ?></strong><div class="text-muted"><?= e($desc) ?></div></td>
          <td class="small text-nowrap"><?= $l ? e(fmt_datetime($l['started_at'])) . '<div class="text-muted">' . e($l['triggered_by']) . '</div>' : '<span class="text-warning">never</span>' ?></td>
          <td class="small"><?= $l ? status_badge($l['status']) . ' <span class="text-muted">' . e(mb_strimwidth((string) $l['summary'], 0, 80, '…')) . '</span>' : '' ?></td>
          <td><form method="post" action="/admin/system/run"><?= csrf_field() ?><input type="hidden" name="job" value="<?= e($k) ?>"><button class="btn btn-sm btn-light" aria-label="Run <?= e($k) ?>"><i class="bi bi-play"></i></button></form></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <div class="card-footer small text-muted">Schedule <code>php bin/cron.php</code> every 15 minutes (Windows Task Scheduler or cron). See INSTALL.md.</div>
    </div>
    <div class="card"><div class="card-header">Recent task runs</div><div class="table-responsive" style="max-height:320px"><table class="table table-sm mb-0"><thead><tr><th>Task</th><th>Started</th><th>Status</th><th>Summary</th></tr></thead><tbody>
      <?php foreach ($runs as $r): ?><tr><td class="small"><?= e($r['job']) ?></td><td class="small text-nowrap"><?= e(fmt_datetime($r['started_at'])) ?></td><td><?= status_badge($r['status']) ?></td><td class="small"><?= e((string) $r['summary']) ?></td></tr><?php endforeach; ?>
      <?php if (!$runs): ?><tr><td colspan="4" class="small text-muted p-3">No runs yet.</td></tr><?php endif; ?>
    </tbody></table></div></div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-4"><div class="card-header">Health checks</div><ul class="list-group list-group-flush small">
      <?php foreach ($checks as [$name, $value, $ok]): ?><li class="list-group-item d-flex justify-content-between"><span><i class="bi bi-<?= $ok ? 'check-circle-fill text-success' : 'exclamation-triangle-fill text-warning' ?> me-2"></i><?= e($name) ?></span><span class="text-muted"><?= e($value) ?></span></li><?php endforeach; ?>
    </ul></div>
    <div class="card mb-4"><div class="card-header">Record counts</div><div class="card-body small row g-2">
      <?php foreach ($counts as $k => $v): ?><div class="col-4"><div class="fw-bold"><?= number_format((int) $v) ?></div><div class="text-muted"><?= e(label($k)) ?></div></div><?php endforeach; ?>
    </div></div>
    <div class="card"><div class="card-header">Recent PHP errors</div>
      <?php if ($errors): ?><pre class="small mb-0 p-2 bg-light" style="max-height:240px;overflow:auto;white-space:pre-wrap"><?= e(implode("\n", $errors)) ?></pre>
      <?php else: ?><div class="card-body small text-success">No errors logged.</div><?php endif; ?></div>
  </div>
</div>
