<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\CartItem;
use TrailCart\Services\CartService;

/** @var list<array<string, mixed>> $orders */
/** @var array<string, string> $filters */
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$total = (int) ($total ?? 0);
$activeAdminTab = 'orders';

$orderStatuses = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'manual_resolution'];
$paymentStatuses = ['pending', 'authorized', 'paid', 'failed', 'refunded', 'partially_refunded'];
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Order Operations</p>
            <h1 class="mt-1 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Orders</h1>
        </div>
        <p class="text-sm text-[#525a55]"><?= $total ?> matching <?= $total === 1 ? 'order' : 'orders' ?></p>
    </div>

    <form method="GET" action="/admin/orders" class="mt-6 grid gap-3 rounded-2xl border border-[#ddd7cb] bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
        <div>
            <label for="f-order-number" class="block text-xs font-medium text-[#5d6560]">Order Ref</label>
            <input id="f-order-number" name="order_number" type="text" value="<?= e($filters['order_number'] ?? '') ?>" placeholder="TC-..." class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
        </div>
        <div>
            <label for="f-order-status" class="block text-xs font-medium text-[#5d6560]">Order Status</label>
            <select id="f-order-status" name="order_status" class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                <option value="">All</option>
                <?php foreach ($orderStatuses as $s): ?>
                    <option value="<?= e($s) ?>" <?= ($filters['order_status'] ?? '') === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="f-payment-status" class="block text-xs font-medium text-[#5d6560]">Payment Status</label>
            <select id="f-payment-status" name="payment_status" class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                <option value="">All</option>
                <?php foreach ($paymentStatuses as $s): ?>
                    <option value="<?= e($s) ?>" <?= ($filters['payment_status'] ?? '') === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="f-date-from" class="block text-xs font-medium text-[#5d6560]">From Date</label>
            <input id="f-date-from" name="date_from" type="date" value="<?= e($filters['date_from'] ?? '') ?>" class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
        </div>
        <div>
            <label for="f-date-to" class="block text-xs font-medium text-[#5d6560]">To Date</label>
            <input id="f-date-to" name="date_to" type="date" value="<?= e($filters['date_to'] ?? '') ?>" class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="flex-1 rounded-lg bg-[#1f3a2e] px-4 py-2 text-sm font-semibold text-white hover:bg-[#2e5241] transition">Filter</button>
            <a href="/admin/orders" class="rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm text-[#4a524d] hover:bg-[#f5f3ee] transition">Reset</a>
        </div>
    </form>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-[#ddd7cb] bg-white shadow-sm">
        <table class="min-w-full divide-y divide-[#e8e3d9] text-sm">
            <thead class="bg-[#f5f3ee] text-left text-xs font-semibold uppercase tracking-wider text-[#5d6560]">
                <tr>
                    <th class="px-5 py-3.5">Order Ref</th>
                    <th class="px-5 py-3.5">Customer</th>
                    <th class="px-5 py-3.5">Date</th>
                    <th class="px-5 py-3.5 text-right">Total</th>
                    <th class="px-5 py-3.5">Payment</th>
                    <th class="px-5 py-3.5">Order Status</th>
                    <th class="px-5 py-3.5 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#efeae1]">
                <?php if ($orders === []): ?>
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-[#525a55]">No orders match the current filters.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orders as $order): ?>
                        <tr class="hover:bg-[#faf8f4] transition">
                            <td class="px-5 py-3.5 font-mono text-xs font-semibold text-[#1f3a2e]"><?= e((string) $order['order_number']) ?></td>
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-[#1c1f1d]"><?= e((string) $order['customer_name']) ?></p>
                                <p class="text-xs text-[#6a726d]"><?= e((string) $order['customer_email']) ?></p>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-[#525a55] whitespace-nowrap"><?= e((string) $order['created_at']) ?></td>
                            <td class="px-5 py-3.5 text-right font-semibold text-[#1c1f1d] whitespace-nowrap"><?= e(CartItem::formatInr(CartService::decimalToPaise((string) $order['total_amount']))) ?></td>
                            <td class="px-5 py-3.5">
                                <span class="rounded-full bg-[#f5f3ee] px-2.5 py-0.5 text-xs font-semibold uppercase text-[#4a524d]"><?= e((string) $order['payment_status']) ?></span>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold uppercase <?= (string) $order['order_status'] === 'manual_resolution' ? 'bg-[#fdf2f1] text-[#8b2c24]' : ((string) $order['order_status'] === 'confirmed' ? 'bg-[#edf5f0] text-[#1f3a2e]' : 'bg-[#f5f3ee] text-[#4a524d]') ?>"><?= e((string) $order['order_status']) ?></span>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <a href="/admin/orders/<?= (int) $order['id'] ?>" class="rounded-md border border-[#1f3a2e] px-3 py-1 text-xs font-medium text-[#1f3a2e] hover:bg-[#1f3a2e] hover:text-white transition">Details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <?php
        $queryBase = array_filter($filters, static fn (string $v): bool => $v !== '');
        ?>
        <nav aria-label="Pagination" class="mt-6 flex items-center justify-center gap-2">
            <?php if ($page > 1): ?>
                <a href="/admin/orders?<?= e(http_build_query($queryBase + ['page' => $page - 1])) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e] hover:bg-[#e8e3d9]">Previous</a>
            <?php endif; ?>
            <span class="px-3 text-sm text-[#525a55]">Page <?= $page ?> of <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="/admin/orders?<?= e(http_build_query($queryBase + ['page' => $page + 1])) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e] hover:bg-[#e8e3d9]">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
