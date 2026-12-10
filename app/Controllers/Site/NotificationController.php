<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Services\NotificationService;

final class NotificationController extends Controller
{
    public function index(Request $req): Response
    {
        $u = $this->user();
        $filter = $req->str('filter');
        $where = 'user_id = :u' . ($filter === 'unread' ? ' AND read_at IS NULL' : '');
        $page = new Paginator("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC, id DESC",
            "SELECT COUNT(*) FROM notifications WHERE $where", ['u' => $u['id']], $req->int('page', 1), 20);
        return $this->view('shared/notifications', ['page' => $page, 'filter' => $filter]);
    }

    public function read(Request $req): Response
    {
        $u = $this->user();
        $id = $req->int('id');
        NotificationService::markRead((int) $u['id'], $id ?: null);
        if ($req->isAjax()) {
            return $this->json(['ok' => true]);
        }
        return $this->back($req, '/notifications');
    }

    public function feed(Request $req): Response
    {
        $u = $this->user();
        return $this->json(['unread' => NotificationService::unreadCount((int) $u['id']), 'items' => NotificationService::recent((int) $u['id'], 10)]);
    }
}
