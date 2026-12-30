<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\Product;

/** @var Product $product */
/** @var array<string, string> $errors */
$errors = isset($errors) && is_array($errors) ? $errors : [];
/** @var array<string, string> $old */
$old = isset($old) && is_array($old) ? $old : [];
$activeChecked = ($old['is_active'] ?? ($product->isActive ? '1' : '0')) === '1';
?>
<section class="mx-auto max-w-3xl px-4 sm:px-6 py-10 sm:py-14">
    <div class="mb-6">
        <a href="/admin/products" class="text-sm font-medium text-[#1f3a2e] hover:underline">&larr; Back to Manage Products</a>
    </div>

    <div class="rounded-2xl border border-[#ddd7cb] bg-white p-6 sm:p-10 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Admin Catalogue</p>
                <h1 class="mt-2 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Edit Product</h1>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $product->isActive ? 'bg-[#edf5f0] text-[#1f3a2e]' : 'bg-[#f1ece4] text-[#6d6255]' ?>">
                <?= $product->isActive ? 'Currently Active' : 'Currently Inactive' ?>
            </span>
        </div>

        <?php if (isset($errors['general'])): ?>
            <div role="alert" class="mt-6 rounded-xl border border-[#e6b9b4] bg-[#fdf2f1] px-4 py-3 text-sm font-medium text-[#8b2c24]">
                <?= e($errors['general']) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="/admin/products/<?= $product->id ?>/update" class="mt-7 space-y-5" novalidate>
            <?= csrf_field() ?>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="product-name" class="block text-sm font-medium text-[#1c1f1d]">Product name</label>
                    <input
                        id="product-name"
                        name="name"
                        type="text"
                        required
                        maxlength="180"
                        value="<?= e($old['name'] ?? $product->name) ?>"
                        class="mt-1.5 block w-full rounded-lg border <?= isset($errors['name']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                    >
                    <?php if (isset($errors['name'])): ?>
                        <p class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['name']) ?></p>
                    <?php endif; ?>
                </div>

                <div>
                    <label for="product-slug" class="block text-sm font-medium text-[#1c1f1d]">Slug</label>
                    <input
                        id="product-slug"
                        name="slug"
                        type="text"
                        required
                        maxlength="200"
                        value="<?= e($old['slug'] ?? $product->slug) ?>"
                        class="mt-1.5 block w-full rounded-lg border font-mono <?= isset($errors['slug']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                    >
                    <?php if (isset($errors['slug'])): ?>
                        <p class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['slug']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="product-category" class="block text-sm font-medium text-[#1c1f1d]">Category</label>
                    <input
                        id="product-category"
                        name="category"
                        type="text"
                        required
                        maxlength="100"
                        value="<?= e($old['category'] ?? $product->category) ?>"
                        class="mt-1.5 block w-full rounded-lg border <?= isset($errors['category']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                    >
                    <?php if (isset($errors['category'])): ?>
                        <p class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['category']) ?></p>
                    <?php endif; ?>
                </div>

                <div>
                    <label for="product-price" class="block text-sm font-medium text-[#1c1f1d]">Base price (INR)</label>
                    <input
                        id="product-price"
                        name="base_price"
                        type="number"
                        step="0.01"
                        min="0"
                        required
                        value="<?= e($old['base_price'] ?? $product->basePrice) ?>"
                        class="mt-1.5 block w-full rounded-lg border <?= isset($errors['base_price']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                    >
                    <?php if (isset($errors['base_price'])): ?>
                        <p class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['base_price']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <label for="product-image" class="block text-sm font-medium text-[#1c1f1d]">Image URL (optional)</label>
                <input
                    id="product-image"
                    name="image"
                    type="text"
                    maxlength="255"
                    value="<?= e($old['image'] ?? ($product->image ?? '')) ?>"
                    class="mt-1.5 block w-full rounded-lg border <?= isset($errors['image']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                >
                <?php if (isset($errors['image'])): ?>
                    <p class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['image']) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="product-description" class="block text-sm font-medium text-[#1c1f1d]">Description</label>
                <textarea
                    id="product-description"
                    name="description"
                    rows="4"
                    class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                ><?= e($old['description'] ?? $product->description) ?></textarea>
            </div>

            <div class="flex items-center gap-2.5">
                <input
                    id="product-active"
                    name="is_active"
                    type="checkbox"
                    value="1"
                    <?= $activeChecked ? 'checked' : '' ?>
                    class="h-4 w-4 rounded border-[#cfc8ba] text-[#1f3a2e] focus:ring-[#2e5241]"
                >
                <label for="product-active" class="text-sm font-medium text-[#1c1f1d]">Active (visible in storefront catalogue)</label>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-2">
                <button type="submit" class="rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#2e5241] transition">Save Changes</button>
                <a href="/admin/products" class="rounded-lg border border-[#cfc8ba] px-5 py-2.5 text-sm font-medium text-[#4a524d] hover:bg-[#f5f3ee] transition">Cancel</a>
            </div>
        </form>

        <?php if ($product->isActive): ?>
            <div class="mt-8 border-t border-[#efeae1] pt-6">
                <p class="text-xs text-[#6a726d]">Deactivating hides this product from the storefront while preserving historical order records.</p>
                <form method="POST" action="/admin/products/<?= $product->id ?>/delete" class="mt-3">
                    <?= csrf_field() ?>
                    <button type="submit" class="rounded-lg border border-[#c56f66] px-4 py-2 text-xs font-semibold text-[#8b2c24] hover:bg-[#fdf2f1] transition">
                        Deactivate Product
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>
