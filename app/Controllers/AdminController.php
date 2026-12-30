<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\AdminMonitoringRepository;

class AdminController extends Controller
{
    public function index(): void
    {
        $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
        $pdo = Database::connection($dbConfig);
        $metrics = (new AdminMonitoringRepository($pdo))->getDashboardMetrics();

        $this->view('admin/dashboard', [
            'title' => 'Admin Dashboard — TrailCart',
            'user' => auth_user(),
            'metrics' => $metrics,
        ]);
    }
}
