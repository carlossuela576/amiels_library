<?php $this->layout('app', ['title' => 'Students', 'breadcrumbs' => ['Dashboard' => '/admin', 'Students' => null]]); ?>
<?php $this->start('actions'); ?>
  <a class="btn btn-primary btn-sm" href="/admin/students/new"><i class="bi bi-person-plus me-1"></i>Add student</a>
  <div class="btn-group btn-group-sm">
    <a class="btn btn-outline-secondary" href="/admin/students/export<?= e(qs(['page' => null])) ?>"><i class="bi bi-download me-1"></i>Export CSV</a>
    <a class="btn btn-outline-secondary" href="/admin/students/export<?= e(qs(['page' => null, 'mask' => 1])) ?>" title="E-mail and phone partially hidden">Masked</a>
  </div>
<?php $this->stop(); ?>
<form class="card card-body mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label small" for="q">Search</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Name, student ID, username, e-mail"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="status">Status</label><select class="form-select form-select-sm" id="status" name="status" data-auto>
      <?php foreach (['' => 'Not archived', 'active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended', 'archived' => 'Archived', 'all' => 'All'] as $k => $v): ?><option value="<?= e($k) ?>"<?= ($_GET['status'] ?? '') === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="department">Department</label><select class="form-select form-select-sm" id="department" name="department" data-auto><option value="">All</option>
      <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"<?= (int) ($_GET['department'] ?? 0) === (int) $d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="flag">Flag</label><select class="form-select form-select-sm" id="flag" name="flag" data-auto>
      <?php foreach (['' => 'Any', 'overdue' => 'Has overdue items', 'fines' => 'Has unpaid fines'] as $k => $v): ?><option value="<?= e($k) ?>"<?= ($_GET['flag'] ?? '') === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-search me-1"></i>Filter</button></div>
  </div>
</form>
<div class="card">
  <?php if ($list->items): ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Student</th><th>Student ID</th><th>Department / course</th><th>Category</th><th class="text-center">On loan</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($list->items as $s): ?>
      <tr>
        <td><a class="fw-semibold" href="/admin/students/<?= (int) $s['id'] ?>"><?= e($s['last_name'] . ', ' . $s['first_name']) ?></a><div class="small text-muted"><?= e($s['email']) ?></div></td>
        <td class="font-monospace small"><?= e($s['student_no']) ?></td>
        <td class="small"><?= e($s['department'] ?? '—') ?><div class="text-muted"><?= e(trim(($s['course'] ?? '') . ' ' . ($s['year_level'] ? 'Yr ' . $s['year_level'] : ''))) ?></div></td>
        <td class="small"><?= e($s['category']) ?></td>
        <td class="text-center"><?= (int) $s['open_loans'] ?></td>
        <td class="text-end<?= (float) $s['balance'] > 0 ? ' text-danger fw-semibold' : '' ?>"><?= e(money($s['balance'])) ?></td>
        <td><?= status_badge($s['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><?= $this->partial('empty', ['icon' => 'people', 'message' => 'No students match your filters.']) ?><?php endif; ?>
</div>
<?= $this->partial('pagination', ['p' => $list]) ?>
