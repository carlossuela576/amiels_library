<?php $this->layout('app', ['title' => 'Audit log', 'breadcrumbs' => ['Dashboard' => '/admin', 'Audit log' => null]]); $g = fn ($k) => $_GET[$k] ?? ''; ?>
<form class="card card-body mb-3" method="get"><div class="row g-2 align-items-end">
  <div class="col-md-2"><label class="form-label small" for="action">Area</label><select class="form-select form-select-sm" id="action" name="action" data-auto><option value="">All</option><?php foreach ($actions as $a): ?><option<?= $g('action') === $a ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label small" for="q">Search</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($g('q')) ?>" placeholder="Summary or username"></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="from">From</label><input type="date" class="form-control form-control-sm" id="from" name="from" value="<?= e($g('from')) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="to">To</label><input type="date" class="form-control form-control-sm" id="to" name="to" value="<?= e($g('to')) ?>"></div>
  <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
</div></form>
<div class="card">
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Summary</th><th>IP</th><?php if ($detail): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($list->items as $a): ?>
      <tr><td class="small text-nowrap"><?= e(fmt_datetime($a['created_at'])) ?></td><td class="small"><?= e($a['username'] ?? 'system') ?></td><td class="small font-monospace"><?= e($a['action']) ?></td>
        <td class="small"><?= e((string) $a['summary']) ?><?= $a['entity_type'] ? ' <span class="text-muted">[' . e($a['entity_type']) . ($a['entity_id'] ? ' #' . e($a['entity_id']) : '') . ']</span>' : '' ?></td>
        <td class="small text-muted"><?= e((string) $a['ip_address']) ?></td>
        <?php if ($detail): ?><td><?php if ($a['before_data'] || $a['after_data']): ?><button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#d<?= (int) $a['id'] ?>" aria-label="Details"><i class="bi bi-chevron-down"></i></button><?php endif; ?></td><?php endif; ?></tr>
      <?php if ($detail && ($a['before_data'] || $a['after_data'])): ?>
        <tr class="collapse" id="d<?= (int) $a['id'] ?>"><td colspan="6" class="bg-light"><div class="row small"><div class="col-md-6"><strong>Before</strong><pre class="mb-0" style="white-space:pre-wrap"><?= e((string) $a['before_data']) ?></pre></div><div class="col-md-6"><strong>After</strong><pre class="mb-0" style="white-space:pre-wrap"><?= e((string) $a['after_data']) ?></pre></div></div></td></tr>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if (!$list->items): ?><tr><td colspan="6" class="text-muted small p-3">No entries.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
<p class="small text-muted mt-2">The audit log is append-only: it cannot be edited or deleted from the application.</p>
