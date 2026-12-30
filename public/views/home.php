<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\Product;
use TrailCart\Services\MediaService;

/** @var list<Product> $featuredProducts */
$featured = isset($featuredProducts) && is_array($featuredProducts) ? $featuredProducts : [];
$currentUser = auth_user();
?>
<section class="relative overflow-hidden bg-[#1f3a2e] text-[#f5f3ee]">
    <svg class="pointer-events-none absolute inset-0 h-full w-full opacity-[0.08]" viewBox="0 0 1200 500" fill="none" aria-hidden="true">
        <path d="M-40 360 Q260 220 560 320 T1240 240" stroke="currentColor" stroke-width="2"/>
        <path d="M-40 410 Q280 270 580 370 T1240 290" stroke="currentColor" stroke-width="2"/>
        <path d="M-40 460 Q300 320 600 420 T1240 340" stroke="currentColor" stroke-width="2"/>
    </svg>

    <div class="relative mx-auto max-w-6xl px-4 sm:px-6 py-16 sm:py-24">
        <div class="max-w-2xl">
            <p class="text-xs font-semibold uppercase tracking-[0.24em] text-[#d6a26d]">TrailCart Travel Gear</p>
            <h1 class="mt-4 font-display text-4xl sm:text-5xl lg:text-6xl font-bold tracking-tight leading-[1.08]">
                Welcome to TrailCart
            </h1>
            <p class="mt-5 text-base sm:text-lg leading-relaxed text-[#d3dcd6]">
                Field-tested backpacks, lighting, and hydration built for weekend ridges, backcountry camps, and long journeys.
            </p>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                <a href="/products" class="inline-flex items-center justify-center rounded-lg bg-[#c47d3b] px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#b06d2e] transition focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    Shop Now
                </a>
                <?php if ($currentUser === null): ?>
                    <a href="/register" class="inline-flex items-center justify-center rounded-lg border border-white/30 px-6 py-3 text-sm font-semibold text-white hover:bg-white/10 transition">
                        Create Account
                    </a>
                <?php elseif (is_admin()): ?>
                    <a href="/admin/products" class="inline-flex items-center justify-center rounded-lg border border-white/30 px-6 py-3 text-sm font-semibold text-white hover:bg-white/10 transition">
                        Manage Catalogue
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<section class="mx-auto max-w-6xl px-4 sm:px-6 py-14 sm:py-20">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#c47d3b]">Curated Essentials</p>
            <h2 class="mt-2 font-display text-2xl sm:text-3xl font-bold tracking-tight text-[#1f3a2e]">Featured Travel Gear</h2>
        </div>
        <a href="/products" class="text-sm font-semibold text-[#1f3a2e] underline decoration-[#c47d3b] decoration-2 underline-offset-4 hover:text-[#2e5241]">
            Browse all products
        </a>
    </div>

    <?php if ($featured === []): ?>
        <div class="mt-8 rounded-2xl border border-[#ddd7cb] bg-white p-10 text-center">
            <p class="text-base font-medium text-[#1c1f1d]">Our catalogue is currently being stocked.</p>
            <p class="mt-1 text-sm text-[#525a55]">Check back soon for new trail essentials.</p>
        </div>
    <?php else: ?>
        <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($featured as $product): ?>
                <article class="group flex flex-col overflow-hidden rounded-2xl border border-[#ddd7cb] bg-white shadow-sm transition hover:shadow-md">
                    <a href="/products/<?= e($product->slug) ?>" class="block aspect-[4/3] overflow-hidden bg-[#e8e3d9]">
                        <?php $webpUrl = MediaService::webpAlternative($product->imageUrl()); ?>
                        <picture>
                            <?php if ($webpUrl !== null): ?>
                                <source srcset="<?= e($webpUrl) ?>" type="image/webp">
                            <?php endif; ?>
                            <img
                                src="<?= e($product->imageUrl()) ?>"
                                alt="<?= e($product->name . ' — ' . $product->category) ?>"
                                width="600"
                                height="450"
                                loading="lazy"
                                decoding="async"
                                class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                            >
                        </picture>
                    </a>
                    <div class="flex flex-1 flex-col p-5">
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-[#5d6560]"><?= e($product->category) ?></p>
                        <h3 class="mt-1.5 font-display text-lg font-bold text-[#1f3a2e]">
                            <a href="/products/<?= e($product->slug) ?>" class="hover:underline underline-offset-2"><?= e($product->name) ?></a>
                        </h3>
                        <p class="mt-2 flex-1 text-sm leading-relaxed text-[#525a55]"><?= e($product->shortDescription()) ?></p>

                        <div class="mt-5 flex items-center justify-between border-t border-[#efeae1] pt-4">
                            <div>
                                <p class="text-xs text-[#6a726d]">Starting at</p>
                                <p class="font-display text-lg font-bold text-[#1c1f1d]"><?= e($product->displayPrice()) ?></p>
                            </div>
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?= $product->isInStock() ? 'bg-[#edf5f0] text-[#1f3a2e]' : 'bg-[#fdf2f1] text-[#8b2c24]' ?>">
                                <?= $product->isInStock() ? 'In Stock' : 'Out of Stock' ?>
                            </span>
                        </div>

                        <a
                            href="/products/<?= e($product->slug) ?>"
                            class="mt-4 inline-flex w-full items-center justify-center rounded-lg bg-[#1f3a2e] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#2e5241]"
                        >
                            View Details
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
