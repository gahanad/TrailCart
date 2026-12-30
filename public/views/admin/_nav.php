<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

$activeAdminTab = isset($activeAdminTab) && is_string($activeAdminTab) ? $activeAdminTab : 'dashboard';

$tabs = [
    'dashboard' => ['href' => '/admin', 'label' => 'Dashboard'],
    'orders' => ['href' => '/admin/orders', 'label' => 'Orders'],
    'products' => ['href' => '/admin/products', 'label' => 'Products'],
    'inventory' => ['href' => '/admin/inventory', 'label' => 'Inventory'],
    'reservations' => ['href' => '/admin/reservations', 'label' => 'Reservations'],
    'payments' => ['href' => '/admin/payments', 'label' => 'Payments'],
    'webhooks' => ['href' => '/admin/webhooks', 'label' => 'Webhooks'],
];
?>
<nav aria-label="Admin sections" class="mb-6 flex flex-wrap items-center gap-1.5 border-b border-[#ddd7cb] pb-3">
    <?php foreach ($tabs as $key => $tab): ?>
        <?php $isActive = $activeAdminTab === $key; ?>
        <a
            href="<?= e($tab['href']) ?>"
            class="rounded-lg px-3 py-1.5 text-sm font-medium transition <?= $isActive ? 'bg-[#1f3a2e] text-white' : 'text-[#4a524d] hover:bg-[#e8e3d9] hover:text-[#1f3a2e]' ?>"
            <?= $isActive ? 'aria-current="page"' : '' ?>
        >
            <?= e($tab['label']) ?>
        </a>
    <?php endforeach; ?>
</nav>
