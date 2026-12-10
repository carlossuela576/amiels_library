<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\Site\HomeController;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\CatalogService;
use App\Services\DashboardService;
use App\Services\NotificationService;
use App\Services\PolicyService;

final class DashboardController extends Controller
{
    public function index(Request $req): Response
    {
        $u = $this->user();
        $uid = (int) $u['id'];
        return $this->view('student/dashboard', [
            'd' => DashboardService::student($uid),
            'notes' => NotificationService::recent($uid, 5),
            'announcements' => HomeController::visibleAnnouncements(3),
            'blockers' => PolicyService::blockers($uid, 'request'),
            'maxItems' => PolicyService::maxItemsFor($uid),
            'inUse' => PolicyService::itemsInUse($uid),
            'suggestions' => CatalogService::forStudent($uid),
        ]);
    }
}
