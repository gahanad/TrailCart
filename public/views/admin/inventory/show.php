<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

/** @var array<string, mixed> $variant */
/** @var list<array<string, mixed>> $reservations */
/** @var list<array<string, mixed>> $adjustments */
$activeAdminTab = 'inventory';
$physical = (int) $variant['stock_quantity'];
$reserved = (int) $variant['reserved_quantity'];
$available = (int) $variant['available_stock'];
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>

    <div class="mb-4">
        <a href="/admin/inventory" class="text-sm font-medium text-[#1f3a2e] hover:underline">&larr; Back to Inventory</a>
    </div>

    <div class="rounded-2xl border border-[#ddd7cb] bg-white p-6 sm:p-8 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Variant Inventory Detail</p>
        <h1 class="mt-1 font-display text-2xl sm:text-3xl font-bold text-[#1f3a2e]"><?= e((string) $variant['product_name']) ?> — <?= e((string) $variant['variant_name']) ?></h1>
        <p class="mt-1 font-mono text-xs text-[#6a726d]">SKU: <?= e((string) $variant['sku']) ?></p>

        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl bg-[#f5f3ee] p-4">
                <p class="text-xs uppercase tracking-wider text-[#5d6560]">Physical Stock</p>
                <p class="mt-1 font-display text-3xl font-bold text-[#1c1f1d]"><?= $physical ?></p>
            </div>
            <div class="rounded-xl bg-[#fcf6ed] p-4">
                <p class="text-xs uppercase tracking-wider text-[#7a4b17]">Reserved (Read-Only)</p>
                <p class="mt-1 font-display text-3xl font-bold text-[#7a4b17]"><?= $reserved ?></p>
            </div>
            <div class="rounded-xl bg-[#edf5f0] p-4">
                <p class="text-xs uppercase tracking-wider text-[#1f3a2e]">Available</p>
                <p class="mt-1 font-display text-3xl font-bold text-[#1f3a2e]"><?= $available ?></p>
            </div>
        </div>

        <div class="mt-8 border-t border-[#e8e3d9] pt-6">
            <h2 class="font-display text-lg font-bold text-[#1f3a2e]">Adjust Physical Stock</h2>
            <p class="mt-1 text-xs text-[#6a726d]">Protected by row locking and audit logging. Cannot drop below reserved stock (<?= $reserved ?>). Reserved quantity cannot be edited directly.</p>

            <form method="POST" action="/admin/inventory/<?= (int) $variant['id'] ?>/adjust" class="mt-4 grid gap-3 sm:grid-cols-4">
                <?= csrf_field() ?>
                <div>
                    <label for="new_stock_quantity" class="block text-xs font-medium text-[#5d6560]">New Physical Stock</label>
                    <input id="new_stock_quantity" name="new_stock_quantity" type="number" min="<?= $reserved ?>" step="1" required value="<?= $physical ?>" class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label for="reason" class="block text-xs font-medium text-[#5d6560]">Reason (required)</label>
                    <input id="reason" name="reason" type="text" required minlength="3" maxlength="255" placeholder="e.g. Warehouse restock batch #14" class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full rounded-lg bg-[#1f3a2e] px-4 py-2 text-sm font-semibold text-white hover:bg-[#2e5241] transition">Record Adjustment</button>
                </div>
            </form>
        </div>

        <div class="mt-8 grid gap-6 lg:grid-cols-2">
            <div>
                <h2 class="font-display text-lg font-bold text-[#1f3a2e]">Reservation History</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-[#e8e3d9]">
                    <table class="min-w-full divide-y divide-[#e8e3d9] text-xs">
                        <thead class="bg-[#f5f3ee] text-left font-semibold uppercase text-[#5d6560]">
                            <tr>
                                <th class="px-3 py-2.5">Order</th>
                                <th class="px-3 py-2.5 text-right">Qty</th>
                                <th class="px-3 py-2.5">Status</th>
                                <th class="px-3 py-2.5">Reserved At</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#efeae1]">
                            <?php if ($reservations === []): ?>
                                <tr><td colspan="4" class="px-3 py-4 text-center text-[#525a55]">No reservations for this variant.</td></tr>
                            <?php else: ?>
                                <?php foreach ($reservations as $r): ?>
                                    <tr>
                                        <td class="px-3 py-2.5 font-mono"><a href="/admin/orders/<?= (int) $r['order_id'] ?>" class="text-[#1f3a2e] hover:underline"><?= e((string) $r['order_number']) ?></a></td>
                                        <td class="px-3 py-2.5 text-right"><?= (int) $r['quantity'] ?></td>
                                        <td class="px-3 py-2.5 font-semibold uppercase"><?= e((string) $r['status']) ?></td>
                                        <td class="px-3 py-2.5 whitespace-nowrap"><?= e((string) $r['reserved_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <h2 class="font-display text-lg font-bold text-[#1f3a2e]">Adjustment Audit Log</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-[#e8e3d9]">
                    <table class="min-w-full divide-y divide-[#e8e3d9] text-xs">
                        <thead class="bg-[#f5f3ee] text-left font-semibold uppercase text-[#5d6560]">
                            <tr>
                                <th class="px-3 py-2.5">Admin</th>
                                <th class="px-3 py-2.5">Change</th>
                                <th class="px-3 py-2.5">Reason</th>
                                <th class="px-3 py-2.5">When</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#efeae1]">
                            <?php if ($adjustments === []): ?>
                                <tr><td colspan="4" class="px-3 py-4 text-center text-[#525a55]">No manual stock adjustments recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($adjustments as $a): ?>
                                    <tr>
                                        <td class="px-3 py-2.5"><?= e((string) $a['admin_name']) ?></td>
                                        <td class="px-3 py-2.5 font-mono"><?= (int) $a['old_quantity'] ?> &rarr; <?= (int) $a['new_quantity'] ?></td>
                                        <td class="px-3 py-2.5"><?= e((string) $a['reason']) ?></td>
                                        <td class="px-3 py-2.5 whitespace-nowrap"><?= e((string) $a['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
