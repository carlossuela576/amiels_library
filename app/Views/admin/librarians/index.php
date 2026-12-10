<?php $this->layout('app', ['title' => 'Librarians & administrators', 'breadcrumbs' => ['Dashboard' => '/admin', 'Librarians' => null]]); $me = auth_user(); ?>
<?php $this->start('actions'); ?><a class="btn btn-primary btn-sm" href="/admin/librarians/new"><i class="bi bi-person-plus me-1"></i>Add staff</a><?php $this->stop(); ?>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Name</th><th>Employee no.</th><th>Username / e-mail</th><th>Role</th><th>Last login</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
  <?php foreach ($rows as $s): $self = (int) $s['id'] === (int) $me['id']; ?>
    <tr>
      <td class="fw-semibold"><?= e(full_name($s)) ?><?= $self ? ' <span class="badge text-bg-light">you</span>' : '' ?><div class="small text-muted"><?= e($s['position'] ?? '') ?></div></td>
      <td class="font-monospace small"><?= e($s['employee_no']) ?></td>
      <td class="small"><?= e($s['username']) ?><div class="text-muted"><?= e($s['email']) ?></div></td>
      <td><?= (int) $s['is_admin'] ? '<span class="badge text-bg-dark">Administrator</span>' : '<span class="badge text-bg-secondary">Librarian</span>' ?></td>
      <td class="small"><?= e(fmt_datetime($s['last_login_at'])) ?></td>
      <td><?= status_badge($s['status']) ?></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-light" href="/admin/librarians/<?= (int) $s['id'] ?>/edit">Edit</a>
        <?php if (!$self): ?>
          <form class="d-inline" method="post" action="/admin/librarians/<?= (int) $s['id'] ?>/reset-link" data-confirm="E-mail a password reset link to <?= e($s['email']) ?>?"><?= csrf_field() ?><button class="btn btn-sm btn-light">Reset link</button></form>
          <?php if ($s['status'] === 'active'): ?>
            <form class="d-inline" method="post" action="/admin/librarians/<?= (int) $s['id'] ?>/status" data-confirm="Deactivate <?= e(full_name($s)) ?>? They will no longer be able to sign in." data-reason="Reason" data-confirm-class="btn-danger" data-confirm-text="Deactivate"><?= csrf_field() ?><input type="hidden" name="status" value="suspended"><button class="btn btn-sm btn-outline-danger">Deactivate</button></form>
          <?php else: ?>
            <form class="d-inline" method="post" action="/admin/librarians/<?= (int) $s['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="status" value="active"><button class="btn btn-sm btn-outline-success">Activate</button></form>
          <?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
<p class="small text-muted mt-2">Staff accounts can only be created here by an administrator — public registration always creates student accounts. At least one active administrator must remain.</p>
