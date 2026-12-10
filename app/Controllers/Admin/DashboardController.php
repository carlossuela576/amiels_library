<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\DashboardService;

final class DashboardController extends Controller
{
    public function index(Request $req): Response
    {
        return $this->view('admin/dashboard', ['d' => DashboardService::admin()]);
    }
}
