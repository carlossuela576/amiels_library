<?php
$this->layout('app', ['title' => 'Categories & metadata', 'breadcrumbs' => ['Dashboard' => '/admin', 'Categories & metadata' => null]]);
$fields = $types[$tab][2];
$bools = ['is_active' => 'Active', 'is_pickup' => 'Pickup point', 'is_loanable' => 'Loanable'];
$text = array_diff(array_keys($fields), array_keys($bools));
?>
<ul class="nav nav-pills mb-3 flex-wrap">
  <?php foreach ($types as $k => $t): ?><li class="nav-item"><a class="nav-link<?= $k === $tab ? ' active' : '' ?>" href="/admin/taxonomy?tab=<?= e($k) ?>"><?= e($t[1]) ?></a></li><?php endforeach; ?>
</ul>
<div class="row g-4">
  <div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><?php foreach ($text as $f): ?><th><?= e(label($f)) ?></th><?php endforeach; ?><?php foreach (array_intersect_key($bools, $fields) as $l): ?><th><?= e($l) ?></th><?php endforeach; ?><th>Used</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <?php foreach ($text as $f): ?><td class="small"><?= e($r[$f] ?? '') ?></td><?php endforeach; ?>
        <?php foreach (array_intersect_key($bools, $fields) as $b => $l): ?><td><?= (int) $r[$b] ? '<i class="bi bi-check-lg text-success"></i>' : '<i class="bi bi-dash text-muted"></i>' ?></td><?php endforeach; ?>
        <td><?= (int) $r['used'] ?></td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#edit<?= (int) $r['id'] ?>">Edit</button>
          <?php if (!(int) $r['used']): ?><form class="d-inline" method="post" action="/admin/taxonomy/<?= e($tab) ?>/<?= (int) $r['id'] ?>/delete" data-confirm="Delete this entry?" data-confirm-class="btn-danger" data-confirm-text="Delete"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form><?php endif; ?>
        </td>
      </tr>
      <tr class="collapse" id="edit<?= (int) $r['id'] ?>"><td colspan="<?= count($fields) + 2 ?>" class="bg-light">
        <form method="post" action="/admin/taxonomy/<?= e($tab) ?>" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <?php foreach ($text as $f): ?><div class="col"><label class="form-label small"><?= e(label($f)) ?></label><input class="form-control form-control-sm" name="<?= e($f) ?>" value="<?= e($r[$f] ?? '') ?>"></div><?php endforeach; ?>
          <?php foreach (array_intersect_key($bools, $fields) as $b => $l): ?><div class="col-auto form-check mb-1"><input class="form-check-input" type="checkbox" name="<?= $b ?>" value="1" id="<?= $b . $r['id'] ?>"<?= (int) $r[$b] ? ' checked' : '' ?>><label class="form-check-label small" for="<?= $b . $r['id'] ?>"><?= e($l) ?></label></div><?php endforeach; ?>
          <div class="col-auto"><button class="btn btn-sm btn-primary">Save</button></div>
        </form>
      </td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div></div>
  <div class="col-lg-4"><div class="card"><div class="card-header">Add <?= e(strtolower($types[$tab][1])) ?></div><div class="card-body">
    <form method="post" action="/admin/taxonomy/<?= e($tab) ?>" novalidate><?= csrf_field() ?>
      <?php foreach ($text as $f): ?><div class="mb-2"><label class="form-label small" for="n_<?= e($f) ?>"><?= e(label($f)) ?><?= str_contains($fields[$f], 'required') ? ' *' : '' ?></label><input class="form-control form-control-sm<?= is_invalid($f) ?>" id="n_<?= e($f) ?>" name="<?= e($f) ?>" value="<?= old($f) ?>"><?= field_error($f) ?></div><?php endforeach; ?>
      <?php foreach (array_intersect_key($bools, $fields) as $b => $l): ?><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="<?= $b ?>" value="1" id="n_<?= $b ?>" checked><label class="form-check-label small" for="n_<?= $b ?>"><?= e($l) ?></label></div><?php endforeach; ?>
      <button class="btn btn-primary btn-sm">Add</button>
    </form>
    <p class="small text-muted mt-3 mb-0">Entries that are in use cannot be deleted, so records keep their history.</p>
  </div></div></div>
</div>
