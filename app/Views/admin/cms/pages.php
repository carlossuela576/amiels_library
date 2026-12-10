<?php $this->layout('app', ['title' => 'Website pages & FAQs', 'breadcrumbs' => ['Dashboard' => '/admin', 'Website pages' => null]]); ?>
<div class="card mb-4"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Page</th><th>Address</th><th>Footer</th><th>Status</th><th>Last edited</th><th></th></tr></thead><tbody>
  <?php foreach ($pages as $p): ?><tr><td class="fw-semibold"><?= e($p['title']) ?></td><td class="small"><a href="/page/<?= e($p['slug']) ?>" target="_blank">/page/<?= e($p['slug']) ?></a></td>
    <td><?= (int) $p['show_in_footer'] ? '<i class="bi bi-check-lg text-success"></i>' : '' ?></td><td><?= (int) $p['is_published'] ? status_badge('published') : '<span class="badge text-bg-secondary">hidden</span>' ?></td>
    <td class="small"><?= e(fmt_datetime($p['updated_at'])) ?> <span class="text-muted"><?= e($p['username'] ?? '') ?></span></td><td class="text-end"><a class="btn btn-sm btn-light" href="/admin/pages/<?= (int) $p['id'] ?>/edit">Edit</a></td></tr><?php endforeach; ?>
  </tbody></table></div></div>

<h2 class="h5 serif" id="faqs">Frequently asked questions</h2>
<div class="row g-4">
  <div class="col-lg-7">
    <?php foreach ($faqs as $f): ?>
      <div class="card mb-2"><div class="card-body py-2">
        <form method="post" action="/admin/faqs" class="row g-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
          <div class="col-10"><input class="form-control form-control-sm fw-semibold" name="question" value="<?= e($f['question']) ?>" required aria-label="Question"></div>
          <div class="col-2"><input type="number" class="form-control form-control-sm" name="sort_order" value="<?= (int) $f['sort_order'] ?>" aria-label="Order"></div>
          <div class="col-12"><textarea class="form-control form-control-sm" name="answer" rows="2" required aria-label="Answer"><?= e($f['answer']) ?></textarea></div>
          <div class="col-12 d-flex align-items-center gap-2"><div class="form-check me-auto"><input class="form-check-input" type="checkbox" name="is_published" value="1" id="fp<?= (int) $f['id'] ?>"<?= (int) $f['is_published'] ? ' checked' : '' ?>><label class="form-check-label small" for="fp<?= (int) $f['id'] ?>">Published</label></div>
            <button class="btn btn-sm btn-outline-primary">Save</button></div>
        </form>
        <form method="post" action="/admin/faqs/<?= (int) $f['id'] ?>/delete" data-confirm="Delete this FAQ?" data-confirm-class="btn-danger" data-confirm-text="Delete" class="text-end"><?= csrf_field() ?><button class="btn btn-link btn-sm text-danger p-0">Delete</button></form>
      </div></div>
    <?php endforeach; ?>
  </div>
  <div class="col-lg-5"><div class="card"><div class="card-header">Add FAQ</div><div class="card-body">
    <form method="post" action="/admin/faqs"><?= csrf_field() ?>
      <div class="mb-2"><label class="form-label small" for="nq">Question</label><input class="form-control form-control-sm" id="nq" name="question" required></div>
      <div class="mb-2"><label class="form-label small" for="na">Answer</label><textarea class="form-control form-control-sm" id="na" name="answer" rows="3" required></textarea></div>
      <div class="row g-2 align-items-center"><div class="col-4"><input type="number" class="form-control form-control-sm" name="sort_order" value="<?= count($faqs) + 1 ?>" aria-label="Order"></div>
        <div class="col-4 form-check"><input class="form-check-input" type="checkbox" name="is_published" value="1" id="np" checked><label class="form-check-label small" for="np">Published</label></div>
        <div class="col-4"><button class="btn btn-sm btn-primary w-100">Add</button></div></div>
    </form>
  </div></div></div>
</div>
