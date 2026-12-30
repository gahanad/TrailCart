<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

/** @var list<array<string, mixed>> $reservations */
$statusFilter = (string) ($statusFilter ?? '');
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$total = (int) ($total ?? 0);
$activeAdminTab = 'reservations';
$statuses = ['', 'active', 'confirmed', 'released', 'expired'];
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Read-Only Monitoring</p>
            <h1 class="mt-1 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Stock Reservations</h1>
            <p class="mt-1 text-sm text-[#525a55]">Transitions are strictly controlled by InventoryReservationService and the expiry CLI.</p>
        </div>
        <p class="text-sm text-[#525a55]"><?= $total ?> records</p>
    </div>

    <div class="mt-5 flex flex-wrap gap-2">
        <?php foreach ($statuses as $s): ?>
            <?php $active = $statusFilter === $s; ?>
            <a
                href="<?= $s === '' ? '/admin/reservations' : '/admin/reservations?status=' . e($s) ?>"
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
                    <th class="px-4 py-3">Product &amp; Variant</th>
                    <th class="px-4 py-3 text-right">Qty</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Order State</th>
                    <th class="px-4 py-3">Reserved / Expires</th>
                    <th class="px-4 py-3">Confirmed / Released</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#efeae1] text-xs">
                <?php if ($reservations === []): ?>
                    <tr><td colspan="8" class="px-4 py-10 text-center text-sm text-[#525a55]">No reservations found for this filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($reservations as $r): ?>
                        <tr class="hover:bg-[#faf8f4]">
                            <td class="px-4 py-3 font-mono">#<?= (int) $r['id'] ?></td>
                            <td class="px-4 py-3 font-mono"><a href="/admin/orders/<?= (int) $r['order_id'] ?>" class="text-[#1f3a2e] hover:underline"><?= e((string) $r['order_number']) ?></a></td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-[#1c1f1d]"><?= e((string) $r['product_name']) ?></p>
                                <p class="text-[#525a55]"><?= e((string) $r['variant_name']) ?> (<?= e((string) $r['sku']) ?>)</p>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold"><?= (int) $r['quantity'] ?></td>
                            <td class="px-4 py-3 font-semibold uppercase"><?= e((string) $r['status']) ?></td>
                            <td class="px-4 py-3 uppercase text-[#4a524d]"><?= e((string) $r['order_status']) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div>Res: <?= e((string) $r['reserved_at']) ?></div>
                                <div class="text-[#6a726d]">Exp: <?= e((string) $r['expires_at']) ?></div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <?= e((string) ($r['confirmed_at'] ?? $r['released_at'] ?? '—')) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav aria-label="Pagination" class="mt-6 flex items-center justify-center gap-2">
            <?php if ($page > 1): ?>
                <a href="/admin/reservations?<?= e(http_build_query(array_filter(['status' => $statusFilter, 'page' => $page - 1]))) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e]">Previous</a>
            <?php endif; ?>
            <span class="px-3 text-sm text-[#525a55]">Page <?= $page ?> of <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="/admin/reservations?<?= e(http_build_query(array_filter(['status' => $statusFilter, 'page' => $page + 1]))) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e]">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
