<?php $tag = !empty($href) ? 'a' : 'div'; ?>
<<?= $tag ?> class="stat-card"<?= !empty($href) ? ' href="' . e($href) . '"' : '' ?>>
  <div class="icon ic-<?= e($color ?? 'navy') ?>"><i class="bi bi-<?= e($icon) ?>"></i></div>
  <div class="min-w-0"><div class="value"><?= e($value) ?></div><div class="label"><?= e($label) ?></div></div>
</<?= $tag ?>>
