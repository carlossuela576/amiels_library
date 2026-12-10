<?php
$this->layout('app', ['title' => 'Circulation rules', 'breadcrumbs' => ['Dashboard' => '/admin', 'Circulation rules' => null]]);
$r = $edit ?? [];
$v = fn ($k, $d = '') => old($k, $r[$k] ?? $d);
?>
<p class="small text-muted">Each loan uses the most specific matching rule: <em>category + collection</em> → <em>category + any</em> → <em>any + collection</em> → <em>default</em>. The rule's terms are copied onto the loan at checkout, so changes affect new loans only. Non-loanable collections (e.g. Reference) can never be borrowed.</p>
<div class="card mb-4"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead><tr><th>Borrower category</th><th>Collection</th><th class="text-center">Loan days</th><th class="text-center">Max items</th><th class="text-center">Renewals × days</th><th class="text-end">Fine/day</th><th class="text-center">Grace</th><th class="text-end">Max fine</th><th class="text-center">Holds</th><th></th></tr></thead><tbody>
  <?php foreach ($rules as $x): $default = $x['borrower_category_id'] === null && $x['collection_type_id'] === null; ?>
    <tr<?= $edit && (int) $edit['id'] === (int) $x['id'] ? ' class="table-warning"' : '' ?>><td><?= e($x['cat'] ?? 'Any') ?><?= $default ? ' <span class="badge text-bg-dark">default</span>' : '' ?></td><td><?= e($x['ctype'] ?? 'Any') ?></td>
      <td class="text-center"><?= (int) $x['loan_days'] ?></td><td class="text-center"><?= (int) $x['max_items'] ?></td><td class="text-center"><?= (int) $x['max_renewals'] ?> × <?= (int) $x['renewal_days'] ?></td>
      <td class="text-end"><?= e(money($x['fine_per_day'])) ?></td><td class="text-center"><?= (int) $x['grace_days'] ?></td><td class="text-end"><?= $x['max_fine'] !== null ? e(money($x['max_fine'])) : '—' ?></td>
      <td class="text-center"><?= (int) $x['holds_allowed'] ? (int) $x['max_holds'] : 'No' ?></td>
      <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="/admin/rules?edit=<?= (int) $x['id'] ?>">Edit</a>
        <?php if (!$default): ?><form class="d-inline" method="post" action="/admin/rules/<?= (int) $x['id'] ?>/delete" data-confirm="Delete this rule? Matching loans will fall back to a more general rule." data-confirm-class="btn-danger" data-confirm-text="Delete"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
<form method="post" action="/admin/rules" class="card" novalidate><div class="card-header"><?= $edit ? 'Edit rule' : 'Add rule' ?></div><div class="card-body"><?= csrf_field() ?><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
  <div class="row g-3">
    <div class="col-md-3"><label class="form-label small" for="borrower_category_id">Borrower category</label><select class="form-select form-select-sm" id="borrower_category_id" name="borrower_category_id"><option value="">Any</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $v('borrower_category_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small" for="collection_type_id">Collection type</label><select class="form-select form-select-sm" id="collection_type_id" name="collection_type_id"><option value="">Any</option><?php foreach ($ctypes as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $v('collection_type_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?><?= (int) $c['is_loanable'] ? '' : ' (not loanable)' ?></option><?php endforeach; ?></select></div>
    <?php foreach (['loan_days' => ['Loan days', 14], 'max_items' => ['Max items', 3], 'max_renewals' => ['Max renewals', 1], 'renewal_days' => ['Renewal days', 7], 'grace_days' => ['Grace days', 0], 'max_holds' => ['Max holds', 3]] as $k => [$l, $d]): ?>
      <div class="col-4 col-md-1"><label class="form-label small" for="<?= $k ?>"><?= $l ?></label><input type="number" min="0" class="form-control form-control-sm<?= is_invalid($k) ?>" id="<?= $k ?>" name="<?= $k ?>" value="<?= $v($k, $d) ?>"><?= field_error($k) ?></div>
    <?php endforeach; ?>
    <div class="col-6 col-md-2"><label class="form-label small" for="fine_per_day">Fine per day (₱)</label><input class="form-control form-control-sm<?= is_invalid('fine_per_day') ?>" id="fine_per_day" name="fine_per_day" value="<?= $v('fine_per_day', '5.00') ?>"><?= field_error('fine_per_day') ?></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="max_fine">Max fine (₱, blank = global)</label><input class="form-control form-control-sm<?= is_invalid('max_fine') ?>" id="max_fine" name="max_fine" value="<?= $v('max_fine') ?>"><?= field_error('max_fine') ?></div>
    <div class="col-md-2 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="holds_allowed" name="holds_allowed" value="1"<?= (int) $v('holds_allowed', 1) ? ' checked' : '' ?>><label class="form-check-label small" for="holds_allowed">Reservations allowed</label></div></div>
  </div>
</div><div class="card-footer"><button class="btn btn-primary btn-sm">Save rule</button><?php if ($edit): ?> <a class="btn btn-light btn-sm" href="/admin/rules">Cancel</a><?php endif; ?></div></form>
