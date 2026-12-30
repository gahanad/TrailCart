<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Core\Session;
use TrailCart\Repositories\AdminMonitoringRepository;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\StockReservationRepository;
use TrailCart\Services\AdminOrderService;

class AdminOrderController extends Controller
{
    private const PER_PAGE = 15;

    public function index(): void
    {
        $pageRaw = $_GET['page'] ?? '1';
        $page = is_string($pageRaw) && ctype_digit($pageRaw) ? max(1, (int) $pageRaw) : 1;

        $filters = [
            'order_status' => trim((string) ($_GET['order_status'] ?? '')),
            'payment_status' => trim((string) ($_GET['payment_status'] ?? '')),
            'order_number' => trim((string) ($_GET['order_number'] ?? '')),
            'date_from' => trim((string) ($_GET['date_from'] ?? '')),
            'date_to' => trim((string) ($_GET['date_to'] ?? '')),
        ];

        $repo = $this->monitoringRepo();
        $total = $repo->countOrders($filters);
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * self::PER_PAGE;

        $orders = $repo->listOrders($filters, self::PER_PAGE, $offset);

        $this->view('admin/orders/index', [
            'title' => 'Orders — TrailCart Admin',
            'orders' => $orders,
            'filters' => $filters,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
        ]);
    }

    public function show(string $id): void
    {
        $orderId = $this->parseId($id);
        if ($orderId === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $pdo = $this->db();
        $monitoring = new AdminMonitoringRepository($pdo);
        $order = $monitoring->findOrderWithCustomerById($orderId);

        if ($order === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $orderRepo = new OrderRepository($pdo);
        $service = new AdminOrderService($pdo, $orderRepo, new StockReservationRepository($pdo), $monitoring);

        $this->view('admin/orders/show', [
            'title' => 'Order ' . ($order['order_number'] ?? '') . ' — TrailCart Admin',
            'order' => $order,
            'items' => $orderRepo->getOrderItems($orderId),
            'payments' => $monitoring->getOrderPayments($orderId),
            'reservations' => $monitoring->getOrderReservations($orderId),
            'history' => $monitoring->getOrderStatusHistory($orderId),
            'allowedStatuses' => $service->allowedNextStatuses(
                (string) $order['order_status'],
                (string) $order['payment_status']
            ),
        ]);
    }

    public function updateStatus(string $id): void
    {
        $orderId = $this->parseId($id);
        if ($orderId === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $admin = auth_user();
        if ($admin === null) {
            $this->redirect('/login');
            return;
        }

        // Ignore any client-supplied payment_status or payment fields.
        $newStatus = (string) ($_POST['order_status'] ?? '');
        $note = (string) ($_POST['note'] ?? '');

        $pdo = $this->db();
        $service = new AdminOrderService(
            $pdo,
            new OrderRepository($pdo),
            new StockReservationRepository($pdo),
            new AdminMonitoringRepository($pdo)
        );

        $result = $service->transitionOrderStatus($orderId, $newStatus, $admin['id'], $note);

        if (!$result['ok']) {
            if ($result['status'] === 404) {
                $this->text('404 Not Found', 404);
                return;
            }
            Session::flash('error', $result['error'] ?? 'Invalid status transition.');
            $this->redirect('/admin/orders/' . $orderId);
            return;
        }

        Session::flash('success', $result['message'] ?? 'Order status updated.');
        $this->redirect('/admin/orders/' . $orderId);
    }

    private function parseId(string $raw): ?int
    {
        if (!ctype_digit($raw)) {
            return null;
        }
        $val = (int) $raw;

        return $val > 0 ? $val : null;
    }

    private function db(): \PDO
    {
        $config = require dirname(__DIR__, 2) . '/config/database.php';
        return Database::connection($config);
    }

    private function monitoringRepo(): AdminMonitoringRepository
    {
        return new AdminMonitoringRepository($this->db());
    }
}
