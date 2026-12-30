<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\CartItem;
use TrailCart\Services\CartService;

/** @var list<array<string, mixed>> $payments */
$statusFilter = (string) ($statusFilter ?? '');
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$total = (int) ($total ?? 0);
$activeAdminTab = 'payments';
$statuses = ['', 'captured', 'failed', 'pending', 'authorized', 'created'];
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Read-Only Monitoring</p>
            <h1 class="mt-1 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Payments</h1>
            <p class="mt-1 text-sm text-[#525a55]">Payment statuses are controlled strictly by verified Razorpay callbacks and webhooks. No secrets are displayed.</p>
        </div>
        <p class="text-sm text-[#525a55]"><?= $total ?> records</p>
    </div>

    <div class="mt-5 flex flex-wrap gap-2">
        <?php foreach ($statuses as $s): ?>
            <?php $active = $statusFilter === $s; ?>
            <a
                href="<?= $s === '' ? '/admin/payments' : '/admin/payments?status=' . e($s) ?>"
                class="rounded-full px-3.5 py-1.5 text-xs font-semibold uppercase tracking-wider transition <?= $active ? 'bg-[#1f3a2e] text-white' : 'border border-[#cfc8ba] bg-white text-[#4a524d] hover:bg-[#e8e3d9]' ?>"
            >
                <?= $s === '' ? 'All' : e($s) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-[#ddd7cb] bg-white shadow-sm">
        <table class="min-w-full divide-y divide-[#e8e3d9] text-sm">
            <thead class="bg-[#f5f3ee] text-left text-xs font-semibold uppercase tracking-wider text-[#5d6560]">
                <tr>
                    <th class="px-4 py-3">ID</th>
                    <th class="px-4 py-3">Order Ref</th>
                    <th class="px-4 py-3">Razorpay Order ID</th>
                    <th class="px-4 py-3">Razorpay Payment ID</th>
                    <th class="px-4 py-3 text-right">Amount</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Sig Verified</th>
                    <th class="px-4 py-3">Created</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#efeae1] text-xs">
                <?php if ($payments === []): ?>
                    <tr><td colspan="8" class="px-4 py-10 text-center text-sm text-[#525a55]">No payment records found for this filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($payments as $p): ?>
                        <tr class="hover:bg-[#faf8f4]">
                            <td class="px-4 py-3 font-mono">#<?= (int) $p['id'] ?></td>
                            <td class="px-4 py-3 font-mono"><a href="/admin/orders/<?= (int) $p['order_id'] ?>" class="text-[#1f3a2e] hover:underline"><?= e((string) $p['order_number']) ?></a></td>
                            <td class="px-4 py-3 font-mono"><?= e((string) ($p['gateway_order_id'] ?? '—')) ?></td>
                            <td class="px-4 py-3 font-mono"><?= e((string) ($p['gateway_payment_id'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-right font-semibold whitespace-nowrap"><?= e(CartItem::formatInr(CartService::decimalToPaise((string) $p['amount']))) ?> <?= e((string) $p['currency']) ?></td>
                            <td class="px-4 py-3 font-semibold uppercase"><?= e((string) $p['status']) ?></td>
                            <td class="px-4 py-3"><?= ((int) $p['signature_verified'] === 1) ? 'Yes' : 'No' ?></td>
                            <td class="px-4 py-3 whitespace-nowrap"><?= e((string) $p['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav aria-label="Pagination" class="mt-6 flex items-center justify-center gap-2">
            <?php if ($page > 1): ?>
                <a href="/admin/payments?<?= e(http_build_query(array_filter(['status' => $statusFilter, 'page' => $page - 1]))) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e]">Previous</a>
            <?php endif; ?>
            <span class="px-3 text-sm text-[#525a55]">Page <?= $page ?> of <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="/admin/payments?<?= e(http_build_query(array_filter(['status' => $statusFilter, 'page' => $page + 1]))) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e]">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
