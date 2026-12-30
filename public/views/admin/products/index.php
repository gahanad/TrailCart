<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\Product;

/** @var list<Product> $products */
$productList = isset($products) && is_array($products) ? $products : [];
$activeAdminTab = 'products';
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 border-b border-[#ddd7cb] pb-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Admin Catalogue</p>
            <h1 class="mt-2 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Manage Products</h1>
            <p class="mt-1 text-sm text-[#525a55]">Create, update, or deactivate products. Deactivation preserves historical orders.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="/admin" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Admin Home</a>
            <a href="/admin/products/create" class="rounded-lg bg-[#1f3a2e] px-4 py-2 text-sm font-semibold text-white hover:bg-[#2e5241] transition">+ Add Product</a>
        </div>
    </div>

    <?php if ($productList === []): ?>
        <div class="mt-8 rounded-2xl border border-[#ddd7cb] bg-white p-12 text-center shadow-sm">
            <p class="text-base font-medium text-[#1c1f1d]">No products in the database yet.</p>
            <a href="/admin/products/create" class="mt-4 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-4 py-2 text-sm font-medium text-white hover:bg-[#2e5241] transition">Create First Product</a>
        </div>
    <?php else: ?>
        <div class="mt-8 overflow-x-auto rounded-2xl border border-[#ddd7cb] bg-white shadow-sm">
            <table class="min-w-full divide-y divide-[#e8e3d9] text-sm">
                <thead class="bg-[#f5f3ee] text-left text-xs font-semibold uppercase tracking-wider text-[#5d6560]">
                    <tr>
                        <th class="px-5 py-3.5">Product</th>
                        <th class="px-5 py-3.5">Category</th>
                        <th class="px-5 py-3.5">Base Price</th>
                        <th class="px-5 py-3.5">Variants</th>
                        <th class="px-5 py-3.5">Avail. Stock</th>
                        <th class="px-5 py-3.5">Status</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#efeae1]">
                    <?php foreach ($productList as $product): ?>
                        <tr class="hover:bg-[#faf8f4] transition">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <img
                                        src="<?= e($product->imageUrl()) ?>"
                                        alt=""
                                        class="h-11 w-14 rounded-lg object-cover bg-[#e8e3d9] shrink-0"
                                    >
                                    <div>
                                        <p class="font-semibold text-[#1c1f1d]"><?= e($product->name) ?></p>
                                        <p class="font-mono text-xs text-[#6a726d]"><?= e($product->slug) ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4 text-[#4a524d]"><?= e($product->category) ?></td>
                            <td class="px-5 py-4 font-medium text-[#1c1f1d]">₹<?= e(number_format((float) $product->basePrice, 2)) ?></td>
                            <td class="px-5 py-4 text-[#4a524d]"><?= $product->variantCount ?></td>
                            <td class="px-5 py-4 text-[#4a524d]"><?= $product->totalAvailableStock ?></td>
                            <td class="px-5 py-4">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $product->isActive ? 'bg-[#edf5f0] text-[#1f3a2e]' : 'bg-[#f1ece4] text-[#6d6255]' ?>">
                                    <?= $product->isActive ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <?php if ($product->isActive): ?>
                                        <a href="/products/<?= e($product->slug) ?>" class="rounded-md px-2.5 py-1.5 text-xs font-medium text-[#4a524d] hover:bg-[#e8e3d9] transition">View</a>
                                    <?php endif; ?>
                                    <a href="/admin/products/<?= $product->id ?>/edit" class="rounded-md border border-[#1f3a2e] px-2.5 py-1.5 text-xs font-medium text-[#1f3a2e] hover:bg-[#1f3a2e] hover:text-white transition">Edit</a>
                                    <?php if ($product->isActive): ?>
                                        <form method="POST" action="/admin/products/<?= $product->id ?>/delete" class="inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="rounded-md border border-[#c56f66] px-2.5 py-1.5 text-xs font-medium text-[#8b2c24] hover:bg-[#fdf2f1] transition">
                                                Deactivate
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
