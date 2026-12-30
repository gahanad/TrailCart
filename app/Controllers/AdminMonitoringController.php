<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\AdminMonitoringRepository;

class AdminMonitoringController extends Controller
{
    private const PER_PAGE = 20;

    public function reservations(): void
    {
        $status = trim((string) ($_GET['status'] ?? ''));
        $statusFilter = $status !== '' ? $status : null;
        $page = $this->parsePage();

        $repo = $this->monitoringRepo();
        $total = $repo->countReservations($statusFilter);
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);

        $this->view('admin/reservations/index', [
            'title' => 'Stock Reservations — TrailCart Admin',
            'reservations' => $repo->listReservations($statusFilter, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'statusFilter' => $status,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
        ]);
    }

    public function payments(): void
    {
        $status = trim((string) ($_GET['status'] ?? ''));
        $statusFilter = $status !== '' ? $status : null;
        $page = $this->parsePage();

        $repo = $this->monitoringRepo();
        $total = $repo->countPayments($statusFilter);
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);

        $this->view('admin/payments/index', [
            'title' => 'Payment Monitoring — TrailCart Admin',
            'payments' => $repo->listPayments($statusFilter, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'statusFilter' => $status,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
        ]);
    }

    public function webhooks(): void
    {
        $status = trim((string) ($_GET['status'] ?? ''));
        $eventType = trim((string) ($_GET['event_type'] ?? ''));
        $statusFilter = $status !== '' ? $status : null;
        $eventTypeFilter = $eventType !== '' ? $eventType : null;
        $page = $this->parsePage();

        $repo = $this->monitoringRepo();
        $total = $repo->countWebhookEvents($statusFilter, $eventTypeFilter);
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);

        $this->view('admin/webhooks/index', [
            'title' => 'Webhook Monitoring — TrailCart Admin',
            'events' => $repo->listWebhookEvents($statusFilter, $eventTypeFilter, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'eventTypes' => $repo->getDistinctWebhookEventTypes(),
            'statusFilter' => $status,
            'eventTypeFilter' => $eventType,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
        ]);
    }

    private function parsePage(): int
    {
        $raw = $_GET['page'] ?? '1';

        return is_string($raw) && ctype_digit($raw) ? max(1, (int) $raw) : 1;
    }

    private function monitoringRepo(): AdminMonitoringRepository
    {
        $config = require dirname(__DIR__, 2) . '/config/database.php';
        $pdo = Database::connection($config);

        return new AdminMonitoringRepository($pdo);
    }
}
