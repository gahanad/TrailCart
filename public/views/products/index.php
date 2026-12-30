<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\Product;
use TrailCart\Services\MediaService;

/** @var array{products: list<Product>, page: int, per_page: int, total: int, total_pages: int} $catalogue */
$products = $catalogue['products'] ?? [];
$page = (int) ($catalogue['page'] ?? 1);
$totalPages = (int) ($catalogue['total_pages'] ?? 1);
$total = (int) ($catalogue['total'] ?? 0);
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-12 sm:py-16">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 border-b border-[#ddd7cb] pb-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Storefront Catalogue</p>
            <h1 class="mt-2 font-display text-3xl sm:text-4xl font-bold tracking-tight text-[#1f3a2e]">Travel Gear</h1>
            <p class="mt-2 text-sm text-[#525a55]">Dependable outdoor equipment ready for your next route.</p>
        </div>
        <p class="text-sm font-medium text-[#525a55]">
            <?= $total ?> active <?= $total === 1 ? 'product' : 'products' ?>
        </p>
    </div>

    <?php if ($products === []): ?>
        <div class="mt-10 rounded-2xl border border-[#ddd7cb] bg-white px-6 py-16 text-center shadow-sm">
            <h2 class="font-display text-xl font-bold text-[#1f3a2e]">No products available yet</h2>
            <p class="mt-2 text-sm text-[#525a55]">Our catalogue is currently empty. Please check back shortly.</p>
            <a href="/" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Return Home</a>
        </div>
    <?php else: ?>
        <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($products as $index => $product): ?>
                <?php
                $isAboveFold = $index < 3;
                $webpUrl = MediaService::webpAlternative($product->imageUrl());
                ?>
                <article class="group flex flex-col overflow-hidden rounded-2xl border border-[#ddd7cb] bg-white shadow-sm transition hover:shadow-md">
                    <a href="/products/<?= e($product->slug) ?>" class="block aspect-[4/3] overflow-hidden bg-[#e8e3d9]">
                        <picture>
                            <?php if ($webpUrl !== null): ?>
                                <source srcset="<?= e($webpUrl) ?>" type="image/webp">
                            <?php endif; ?>
                            <img
                                src="<?= e($product->imageUrl()) ?>"
                                alt="<?= e($product->name . ' — ' . $product->category) ?>"
                                width="600"
                                height="450"
                                loading="<?= $isAboveFold ? 'eager' : 'lazy' ?>"
                                decoding="async"
                                <?= $index === 0 ? 'fetchpriority="high"' : '' ?>
                                class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                            >
                        </picture>
                    </a>

                    <div class="flex flex-1 flex-col p-5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.16em] text-[#5d6560]"><?= e($product->category) ?></span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $product->isInStock() ? 'bg-[#edf5f0] text-[#1f3a2e]' : 'bg-[#fdf2f1] text-[#8b2c24]' ?>">
                                <?= $product->isInStock() ? 'In Stock (' . $product->totalAvailableStock . ')' : 'Out of Stock' ?>
                            </span>
                        </div>

                        <h2 class="mt-2 font-display text-lg font-bold text-[#1f3a2e]">
                            <a href="/products/<?= e($product->slug) ?>" class="hover:underline underline-offset-2"><?= e($product->name) ?></a>
                        </h2>
                        <p class="mt-2 flex-1 text-sm leading-relaxed text-[#525a55]"><?= e($product->shortDescription()) ?></p>

                        <div class="mt-5 flex items-end justify-between border-t border-[#efeae1] pt-4">
                            <div>
                                <p class="text-xs text-[#6a726d]">
                                    <?= $product->variantCount > 1 ? 'Starting at' : 'Price' ?>
                                </p>
                                <p class="font-display text-xl font-bold text-[#1c1f1d]"><?= e($product->displayPrice()) ?></p>
                            </div>
                            <a
                                href="/products/<?= e($product->slug) ?>"
                                class="inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#2e5241]"
                            >
                                View Details
                            </a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav aria-label="Pagination" class="mt-10 flex items-center justify-center gap-2">
                <?php if ($page > 1): ?>
                    <a href="/products?page=<?= $page - 1 ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Previous</a>
                <?php endif; ?>

                <span class="px-3 text-sm font-medium text-[#525a55]">
                    Page <?= $page ?> of <?= $totalPages ?>
                </span>

                <?php if ($page < $totalPages): ?>
                    <a href="/products?page=<?= $page + 1 ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
