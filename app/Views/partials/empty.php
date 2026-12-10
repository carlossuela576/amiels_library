<div class="empty-state">
  <i class="bi bi-<?= e($icon ?? 'inbox') ?>"></i>
  <div class="fw-semibold text-dark"><?= e($message ?? 'Nothing here yet.') ?></div>
  <?php if (!empty($hint)): ?><div class="small mt-1"><?= e($hint) ?></div><?php endif; ?>
  <?php if (!empty($action)): ?><a class="btn btn-sm btn-primary mt-3" href="<?= e($action[1]) ?>"><?= e($action[0]) ?></a><?php endif; ?>
</div>
