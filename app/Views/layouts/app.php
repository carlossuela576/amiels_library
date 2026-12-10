<?php
/** Shell for logged-in users (staff and students). */
$u = auth_user();
$isStaff = $u['role'] === 'staff';
$isAdmin = $isStaff && (int) $u['is_admin'] === 1;
$unread = \App\Services\NotificationService::unreadCount((int) $u['id']);
$recentNotes = \App\Services\NotificationService::recent((int) $u['id'], 6);
$db = \App\Core\Database::get();
$badges = $isStaff ? [
    'requests' => (int) $db->fetchColumn("SELECT COUNT(*) FROM borrowing_requests WHERE status = 'pending'"),
    'disputes' => (int) $db->fetchColumn("SELECT COUNT(*) FROM fine_disputes WHERE status = 'open'"),
    'appts'    => (int) $db->fetchColumn("SELECT COUNT(*) FROM appointments WHERE status = 'pending'"),
    'students' => (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'pending'"),
] : [];
$link = function (string $href, string $icon, string $label, ?int $badge = null, bool $exact = false): string {
    $b = $badge ? '<span class="badge rounded-pill text-bg-warning">' . $badge . '</span>' : '';
    return '<a class="nav-link' . nav_active($href, $exact) . '" href="' . e($href) . '"><i class="bi bi-' . e($icon) . '"></i><span>' . e($label) . '</span>' . $b . '</a>';
};
?>
<!doctype html>
<html lang="en">
<head><?= $this->partial('head', ['title' => $title ?? '']) ?></head>
<body>
<a class="visually-hidden-focusable p-2" href="#content">Skip to content</a>
<div class="app-shell">
  <aside class="sidebar" aria-label="Main navigation">
    <a class="brand" href="<?= $isStaff ? '/admin' : '/student' ?>"><img src="/assets/img/logo.svg" alt=""><span><?= e(setting('library_name')) ?></span></a>
    <nav class="pb-4">
    <?php if ($isStaff): ?>
      <?= $link('/admin', 'speedometer2', 'Dashboard', null, true) ?>
      <div class="nav-section">Circulation</div>
      <?= $link('/admin/circulation', 'upc-scan', 'Circulation desk') ?>
      <?= $link('/admin/returns', 'box-arrow-in-down', 'Returns') ?>
      <?= $link('/admin/requests', 'inbox', 'Borrowing requests', $badges['requests']) ?>
      <?= $link('/admin/loans', 'journal-bookmark', 'Loans') ?>
      <?= $link('/admin/holds', 'hourglass-split', 'Reservations') ?>
      <?= $link('/admin/appointments', 'calendar-check', 'Appointments', $badges['appts']) ?>
      <div class="nav-section">Collection</div>
      <?= $link('/admin/books', 'book', 'Books & copies') ?>
      <?= $link('/admin/inventory', 'boxes', 'Inventory') ?>
      <?= $link('/admin/stocktake', 'clipboard-check', 'Stocktaking') ?>
      <?= $link('/admin/taxonomy', 'tags', 'Categories & metadata') ?>
      <div class="nav-section">People & money</div>
      <?= $link('/admin/students', 'people', 'Students', $badges['students']) ?>
      <?php if ($isAdmin): ?><?= $link('/admin/librarians', 'person-badge', 'Librarians') ?><?php endif; ?>
      <?= $link('/admin/fines', 'cash-coin', 'Fines', $badges['disputes']) ?>
      <?= $link('/admin/payments', 'receipt', 'Payments') ?>
      <div class="nav-section">Insights & content</div>
      <?= $link('/admin/reports', 'bar-chart-line', 'Reports') ?>
      <?= $link('/admin/announcements', 'megaphone', 'Announcements') ?>
      <?= $link('/admin/pages', 'file-earmark-text', 'Website pages') ?>
      <?= $link('/admin/holidays', 'calendar-x', 'Holidays & closures') ?>
      <?= $link('/admin/audit', 'shield-check', 'Audit log') ?>
      <?php if ($isAdmin): ?>
        <div class="nav-section">Administration</div>
        <?= $link('/admin/settings', 'gear', 'Settings') ?>
        <?= $link('/admin/rules', 'sliders', 'Circulation rules') ?>
        <?= $link('/admin/appointment-services', 'calendar-range', 'Appointment services') ?>
        <?= $link('/admin/system', 'cpu', 'System & automation') ?>
        <?= $link('/admin/backups', 'database-down', 'Backup & restore') ?>
      <?php endif; ?>
    <?php else: ?>
      <?= $link('/student', 'speedometer2', 'Dashboard', null, true) ?>
      <?= $link('/catalog', 'search', 'Browse books') ?>
      <div class="nav-section">My library</div>
      <?= $link('/student/loans', 'journal-bookmark', 'My borrowed books') ?>
      <?= $link('/student/requests', 'inbox', 'My requests') ?>
      <?= $link('/student/holds', 'hourglass-split', 'My reservations') ?>
      <?= $link('/student/appointments', 'calendar-check', 'Appointments') ?>
      <div class="nav-section">Account</div>
      <?= $link('/student/fines', 'cash-coin', 'My fines') ?>
      <?= $link('/student/payments', 'receipt', 'My payments') ?>
      <?= $link('/notifications', 'bell', 'Notifications', $unread ?: null) ?>
      <?= $link('/student/profile', 'person-circle', 'My profile') ?>
      <div class="nav-section">Help</div>
      <?= $link('/page/borrowing-guidelines', 'info-circle', 'Borrowing guidelines') ?>
      <?= $link('/faq', 'question-circle', 'FAQ') ?>
    <?php endif; ?>
    </nav>
  </aside>
  <div class="sidebar-backdrop"></div>
  <div class="main">
    <header class="topbar d-flex align-items-center px-3 gap-2">
      <button class="btn btn-light d-lg-none" type="button" data-toggle-sidebar aria-label="Open menu"><i class="bi bi-list"></i></button>
      <?php if ($isStaff): ?>
        <form class="d-none d-md-block flex-grow-1" style="max-width:420px" action="/admin/books" method="get" role="search">
          <div class="input-group input-group-sm"><span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
            <input class="form-control" name="q" placeholder="Search title, author, ISBN, barcode…" aria-label="Search catalogue"></div>
        </form>
      <?php else: ?>
        <form class="d-none d-md-block flex-grow-1" style="max-width:420px" action="/catalog" method="get" role="search">
          <div class="input-group input-group-sm"><span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
            <input class="form-control" name="q" placeholder="Search the catalogue…" data-autocomplete aria-label="Search catalogue"></div>
        </form>
      <?php endif; ?>
      <div class="ms-auto d-flex align-items-center gap-2">
        <a class="btn btn-light btn-sm d-none d-sm-inline-block" href="/" title="Library website"><i class="bi bi-house"></i></a>
        <div class="dropdown">
          <button class="btn btn-light btn-sm position-relative" data-bs-toggle="dropdown" aria-label="Notifications"><i class="bi bi-bell"></i>
            <?php if ($unread): ?><span class="notif-count position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $unread ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end p-0 shadow" style="width:340px">
            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom"><strong class="small">Notifications</strong><a href="#" class="small" data-mark-read>Mark all read</a></div>
            <div style="max-height:360px;overflow:auto">
              <?php foreach ($recentNotes as $n): ?>
                <a class="d-block px-3 py-2 border-bottom text-dark notif-item<?= $n['read_at'] ? '' : ' unread' ?>" href="<?= e($n['link'] ?: '/notifications') ?>">
                  <div class="small fw-semibold"><?= e($n['title']) ?></div>
                  <div class="small text-muted text-truncate"><?= e($n['message']) ?></div>
                  <div class="text-muted" style="font-size:.7rem"><?= e(time_ago($n['created_at'])) ?></div>
                </a>
              <?php endforeach; ?>
              <?php if (!$recentNotes): ?><div class="p-3 small text-muted text-center">No notifications yet.</div><?php endif; ?>
            </div>
            <a class="d-block text-center small py-2" href="/notifications">View all</a>
          </div>
        </div>
        <div class="dropdown">
          <button class="btn btn-light btn-sm d-flex align-items-center gap-2" data-bs-toggle="dropdown">
            <span class="rounded-circle bg-navy text-white d-inline-grid" style="width:26px;height:26px;place-items:center;font-size:.75rem"><?= e(mb_strtoupper(mb_substr($u['first_name'], 0, 1) . mb_substr($u['last_name'], 0, 1))) ?></span>
            <span class="d-none d-md-inline small"><?= e($u['first_name']) ?></span><i class="bi bi-chevron-down small"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow">
            <li class="px-3 py-2 small"><div class="fw-semibold"><?= e(full_name($u)) ?></div><div class="text-muted"><?= $isStaff ? ($isAdmin ? 'Administrator' : 'Librarian') : 'Student · ' . e($u['student_no'] ?? '') ?></div></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= $isStaff ? '/admin/profile' : '/student/profile' ?>"><i class="bi bi-person me-2"></i>My profile</a></li>
            <li><a class="dropdown-item" href="/notifications"><i class="bi bi-bell me-2"></i>Notifications</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><form method="post" action="/logout"><?= csrf_field() ?><button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button></form></li>
          </ul>
        </div>
      </div>
    </header>
    <main class="content" id="content">
      <?php if (!$isStaff && $u['status'] !== 'active'): ?>
        <div class="alert alert-warning d-flex gap-2"><i class="bi bi-exclamation-triangle-fill"></i><div>
          <?php if ($u['status'] === 'suspended'): ?>Your account is <strong>suspended</strong><?= $u['status_reason'] ? ': ' . e($u['status_reason']) : '' ?>. You can view your records but cannot borrow, reserve or book appointments. Please visit the circulation desk.
          <?php else: ?>Your account is <strong>awaiting approval</strong> by the library. You can browse the catalogue in the meantime.<?php endif; ?>
        </div></div>
      <?php elseif (!$isStaff && setting('require_email_verification', false) && !$u['email_verified_at']): ?>
        <div class="alert alert-info d-flex align-items-center gap-2"><i class="bi bi-envelope-exclamation"></i><div class="flex-grow-1">Please verify your e-mail address to start borrowing.</div>
          <form method="post" action="/email/resend"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">Resend link</button></form></div>
      <?php endif; ?>
      <?php if (!empty($breadcrumbs) || !empty($title)): ?>
      <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
        <div class="min-w-0">
          <?php if (!empty($breadcrumbs)): ?>
          <nav aria-label="breadcrumb"><ol class="breadcrumb">
            <?php foreach ($breadcrumbs as $label => $href): ?>
              <?php if ($href): ?><li class="breadcrumb-item"><a href="<?= e($href) ?>"><?= e($label) ?></a></li><?php else: ?><li class="breadcrumb-item active" aria-current="page"><?= e($label) ?></li><?php endif; ?>
            <?php endforeach; ?>
          </ol></nav>
          <?php endif; ?>
          <h1 class="page-title"><?= e($title ?? '') ?></h1>
        </div>
        <div class="d-flex flex-wrap gap-2 no-print"><?= $this->section('actions') ?></div>
      </div>
      <?php endif; ?>
      <?= $content ?>
    </main>
    <footer class="px-4 py-3 small text-muted border-top bg-white no-print">&copy; <?= date('Y') ?> <?= e(setting('library_name')) ?> · <?= e(setting('academic_year')) ?></footer>
  </div>
</div>
<?= $this->partial('scripts', ['charts' => $charts ?? false, 'calendar' => $calendar ?? false, 'scripts' => $scripts ?? []]) ?>
</body>
</html>
