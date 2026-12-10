<?php $id = $id ?? $name; ?>
<div class="input-group has-validation">
  <input class="form-control<?= is_invalid($name) ?>" type="password" id="<?= e($id) ?>" name="<?= e($name) ?>" autocomplete="<?= e($autocomplete ?? 'current-password') ?>"<?= !empty($required) ? ' required' : '' ?> maxlength="200">
  <button class="btn btn-outline-secondary" type="button" data-toggle-password="<?= e($id) ?>" aria-label="Show password"><i class="bi bi-eye"></i></button>
  <?= field_error($name) ?>
</div>
