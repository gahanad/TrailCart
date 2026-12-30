<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

/** @var list<array<string, mixed>> $variants */
$activeAdminTab = 'inventory';
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Stock Overview</p>
            <h1 class="mt-1 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Inventory</h1>
            <p class="mt-1 text-sm text-[#525a55]">Available stock = Physical stock &minus; Reserved stock (computed by MySQL).</p>
        </div>
        <p class="text-sm text-[#525a55]"><?= count($variants) ?> variants</p>
    </div>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-[#ddd7cb] bg-white shadow-sm">
        <table class="min-w-full divide-y divide-[#e8e3d9] text-sm">
            <thead class="bg-[#f5f3ee] text-left text-xs font-semibold uppercase tracking-wider text-[#5d6560]">
                <tr>
                    <th class="px-5 py-3.5">Product &amp; Variant</th>
                    <th class="px-5 py-3.5">SKU</th>
                    <th class="px-5 py-3.5 text-right">Physical</th>
                    <th class="px-5 py-3.5 text-right">Reserved</th>
                    <th class="px-5 py-3.5 text-right">Available</th>
                    <th class="px-5 py-3.5">Status</th>
                    <th class="px-5 py-3.5 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#efeae1]">
                <?php foreach ($variants as $v): ?>
                    <?php
                    $isActive = ((int) $v['product_is_active'] === 1) && ((int) $v['variant_is_active'] === 1);
                    $available = (int) $v['available_stock'];
                    ?>
                    <tr class="hover:bg-[#faf8f4] transition">
                        <td class="px-5 py-3.5">
                            <p class="font-semibold text-[#1c1f1d]"><?= e((string) $v['product_name']) ?></p>
                            <p class="text-xs text-[#525a55]"><?= e((string) $v['variant_name']) ?></p>
                        </td>
                        <td class="px-5 py-3.5 font-mono text-xs text-[#4a524d]"><?= e((string) $v['sku']) ?></td>
                        <td class="px-5 py-3.5 text-right font-medium text-[#1c1f1d]"><?= (int) $v['stock_quantity'] ?></td>
                        <td class="px-5 py-3.5 text-right text-[#7a4b17]"><?= (int) $v['reserved_quantity'] ?></td>
                        <td class="px-5 py-3.5 text-right font-bold <?= $available > 0 ? 'text-[#1f3a2e]' : 'text-[#8b2c24]' ?>"><?= $available ?></td>
                        <td class="px-5 py-3.5">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $isActive ? 'bg-[#edf5f0] text-[#1f3a2e]' : 'bg-[#f1ece4] text-[#6d6255]' ?>">
                                <?= $isActive ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <a href="/admin/inventory/<?= (int) $v['id'] ?>" class="rounded-md border border-[#1f3a2e] px-3 py-1 text-xs font-medium text-[#1f3a2e] hover:bg-[#1f3a2e] hover:text-white transition">Inspect / Adjust</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
