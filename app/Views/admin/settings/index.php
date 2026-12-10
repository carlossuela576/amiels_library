<?php
$this->layout('app', ['title' => 'Settings', 'breadcrumbs' => ['Dashboard' => '/admin', 'Settings' => null]]);
$titles = ['general' => 'General', 'circulation' => 'Circulation & fines', 'accounts' => 'Accounts', 'appointments' => 'Appointments', 'notifications' => 'Notifications', 'maintenance' => 'Maintenance'];
$days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
?>
<ul class="nav nav-tabs mb-3">
  <?php foreach ($groups as $g => $_): ?><li class="nav-item"><a class="nav-link<?= $g === $tab ? ' active' : '' ?>" href="/admin/settings?tab=<?= e($g) ?>"><?= e($titles[$g] ?? label($g)) ?></a></li><?php endforeach; ?>
</ul>
<form method="post" action="/admin/settings" class="card"><div class="card-body"><?= csrf_field() ?><input type="hidden" name="group" value="<?= e($tab) ?>">
  <div class="row g-3">
  <?php foreach ($groups[$tab] as $s): $k = $s['key']; $id = 's_' . $k; $lbl = $s['label'] ?: label($k); ?>
    <?php if ($s['type'] === 'bool'): ?>
      <div class="col-md-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="<?= e($id) ?>" name="s[<?= e($k) ?>]" value="1"<?= $s['value'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="<?= e($id) ?>"><?= e($lbl) ?></label></div></div>
    <?php elseif ($s['type'] === 'json' && $k === 'open_days'): $sel = json_decode((string) $s['value'], true) ?: []; ?>
      <div class="col-12"><div class="form-label"><?= e($lbl) ?></div><input type="hidden" name="s[open_days][]" value="0">
        <?php foreach ($days as $n => $d): ?><div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="od<?= $n ?>" name="s[open_days][]" value="<?= $n ?>"<?= in_array($n, $sel, true) ? ' checked' : '' ?>><label class="form-check-label" for="od<?= $n ?>"><?= $d ?></label></div><?php endforeach; ?>
        <div class="form-text">Closed weekdays are skipped when computing due dates and (optionally) overdue fines.</div></div>
    <?php elseif ($s['type'] === 'text'): ?>
      <div class="col-12"><label class="form-label" for="<?= e($id) ?>"><?= e($lbl) ?></label><textarea class="form-control" id="<?= e($id) ?>" name="s[<?= e($k) ?>]" rows="3"><?= e($s['value']) ?></textarea></div>
    <?php else: ?>
      <div class="col-md-6"><label class="form-label" for="<?= e($id) ?>"><?= e($lbl) ?></label>
        <input class="form-control" id="<?= e($id) ?>" name="s[<?= e($k) ?>]" value="<?= e($s['value']) ?>"<?= $s['type'] === 'time' ? ' type="time"' : ($s['type'] === 'int' ? ' type="number" min="0"' : ($s['type'] === 'decimal' ? ' inputmode="decimal"' : '')) ?>>
        <?php if ($s['type'] === 'decimal'): ?><div class="form-text">Amount in <?= e(setting('currency_code', 'PHP')) ?></div><?php endif; ?></div>
    <?php endif; ?>
  <?php endforeach; ?>
  </div>
</div><div class="card-footer d-flex gap-2 align-items-center"><button class="btn btn-primary">Save <?= e(strtolower($titles[$tab] ?? $tab)) ?> settings</button><span class="small text-muted">Changes are recorded in the audit log.</span></div></form>
<?php if ($tab === 'circulation'): ?><p class="small text-muted mt-2">Loan periods, item limits, renewals and fine rates per borrower category and collection are set in <a href="/admin/rules">Circulation rules</a>.</p><?php endif; ?>
<?php if ($tab === 'notifications'): ?><p class="small text-muted mt-2">E-mail delivery is configured in the server's <code>.env</code> file (MAIL_DRIVER=log writes messages to storage/mail for testing; MAIL_DRIVER=smtp sends them). Credentials are never stored in the database.</p><?php endif; ?>
