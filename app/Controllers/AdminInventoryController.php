<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Core\Session;
use TrailCart\Repositories\AdminMonitoringRepository;
use TrailCart\Repositories\StockReservationRepository;
use TrailCart\Services\AdminInventoryService;

class AdminInventoryController extends Controller
{
    public function index(): void
    {
        $variants = $this->monitoringRepo()->listInventoryVariants();

        $this->view('admin/inventory/index', [
            'title' => 'Inventory Monitoring — TrailCart Admin',
            'variants' => $variants,
        ]);
    }

    public function show(string $variantId): void
    {
        $id = $this->parseId($variantId);
        if ($id === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $repo = $this->monitoringRepo();
        $variant = $repo->findInventoryVariantById($id);

        if ($variant === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $this->view('admin/inventory/show', [
            'title' => 'Inventory ' . ($variant['sku'] ?? '') . ' — TrailCart Admin',
            'variant' => $variant,
            'reservations' => $repo->getVariantReservations($id),
            'adjustments' => $repo->getVariantAdjustments($id),
        ]);
    }

    public function adjust(string $variantId): void
    {
        $id = $this->parseId($variantId);
        if ($id === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $admin = auth_user();
        if ($admin === null) {
            $this->redirect('/login');
            return;
        }

        // reserved_quantity is never accepted from admin forms.
        $newStockRaw = $_POST['new_stock_quantity'] ?? '';
        $reason = (string) ($_POST['reason'] ?? '');

        $pdo = $this->db();
        $service = new AdminInventoryService(
            $pdo,
            new StockReservationRepository($pdo),
            new AdminMonitoringRepository($pdo)
        );

        $result = $service->adjustPhysicalStock($id, $newStockRaw, $reason, $admin['id']);

        if (!$result['ok']) {
            if ($result['status'] === 404) {
                $this->text('404 Not Found', 404);
                return;
            }
            Session::flash('error', $result['error'] ?? 'Unable to adjust stock.');
            $this->redirect('/admin/inventory/' . $id);
            return;
        }

        Session::flash('success', $result['message'] ?? 'Stock adjusted.');
        $this->redirect('/admin/inventory/' . $id);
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
