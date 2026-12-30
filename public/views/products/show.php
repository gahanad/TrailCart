<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\Product;
use TrailCart\Services\MediaService;

/** @var Product|null $product */
if ($product === null):
    ?>
    <section class="mx-auto max-w-2xl px-4 sm:px-6 py-20 text-center">
        <div class="rounded-2xl border border-[#ddd7cb] bg-white p-10 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Error 404</p>
            <h1 class="mt-2 font-display text-3xl font-bold text-[#1f3a2e]">Product Not Found</h1>
            <p class="mt-3 text-sm text-[#525a55]">The item you requested does not exist or is no longer available.</p>
            <a href="/products" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Browse Products</a>
        </div>
    </section>
    <?php
    return;
endif;

$variants = $product->variants;
$defaultVariant = $variants[0] ?? null;
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-14">
    <nav aria-label="Breadcrumb" class="mb-6 text-sm text-[#5d6560]">
        <a href="/" class="hover:text-[#1f3a2e]">Home</a>
        <span class="mx-2">/</span>
        <a href="/products" class="hover:text-[#1f3a2e]">Products</a>
        <span class="mx-2">/</span>
        <span class="font-medium text-[#1c1f1d]"><?= e($product->name) ?></span>
    </nav>

    <div class="grid gap-8 lg:grid-cols-12 lg:items-start">
        <div class="overflow-hidden rounded-2xl border border-[#ddd7cb] bg-[#e8e3d9] shadow-sm lg:col-span-6">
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
                    loading="eager"
                    fetchpriority="high"
                    decoding="async"
                    class="aspect-[4/3] w-full object-cover"
                >
            </picture>
        </div>

        <div class="rounded-2xl border border-[#ddd7cb] bg-white p-6 sm:p-8 shadow-sm lg:col-span-6" data-product-detail>
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#c47d3b]"><?= e($product->category) ?></p>
            <h1 class="mt-2 font-display text-3xl sm:text-4xl font-bold tracking-tight text-[#1f3a2e]"><?= e($product->name) ?></h1>

            <div class="mt-5 flex flex-wrap items-baseline gap-4 border-b border-[#efeae1] pb-5">
                <p id="selected-variant-price" class="font-display text-3xl font-bold text-[#1c1f1d]">
                    <?= e($defaultVariant !== null ? $defaultVariant->formattedPrice() : $product->displayPrice()) ?>
                </p>

                <?php
                $initialInStock = $defaultVariant !== null ? $defaultVariant->isInStock() : $product->isInStock();
                $initialStockCount = $defaultVariant !== null ? $defaultVariant->availableStock() : $product->totalAvailableStock;
                ?>
                <span
                    id="selected-variant-stock-badge"
                    class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold <?= $initialInStock ? 'bg-[#edf5f0] text-[#1f3a2e]' : 'bg-[#fdf2f1] text-[#8b2c24]' ?>"
                >
                    <?= $initialInStock ? 'In Stock (' . $initialStockCount . ' available)' : 'Out of Stock' ?>
                </span>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-[#5d6560]">
                <span>SKU: <strong id="selected-variant-sku" class="font-mono text-[#1c1f1d]"><?= e($defaultVariant !== null ? $defaultVariant->sku : 'N/A') ?></strong></span>
                <span>Category: <strong class="text-[#1c1f1d]"><?= e($product->category) ?></strong></span>
            </div>

            <p class="mt-5 text-sm sm:text-base leading-relaxed text-[#3f4742]">
                <?= e($product->description) ?>
            </p>

            <?php if ($variants !== []): ?>
                <fieldset class="mt-7">
                    <legend class="text-sm font-semibold text-[#1c1f1d]">Select Variant</legend>
                    <div class="mt-3 grid gap-2.5 sm:grid-cols-2" role="radiogroup" aria-label="Product variants">
                        <?php foreach ($variants as $index => $variant): ?>
                            <?php
                            $isSelected = $index === 0;
                            $available = $variant->availableStock();
                            $inStock = $variant->isInStock();
                            $attributesJson = json_encode($variant->attributes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                            ?>
                            <button
                                type="button"
                                data-variant-option
                                data-variant-id="<?= $variant->id ?>"
                                data-variant-name="<?= e($variant->variantName) ?>"
                                data-sku="<?= e($variant->sku) ?>"
                                data-price-formatted="<?= e($variant->formattedPrice()) ?>"
                                data-available-stock="<?= $available ?>"
                                data-in-stock="<?= $inStock ? '1' : '0' ?>"
                                data-attributes="<?= e($attributesJson !== false ? $attributesJson : '{}') ?>"
                                role="radio"
                                aria-checked="<?= $isSelected ? 'true' : 'false' ?>"
                                class="flex flex-col items-start rounded-xl border p-3.5 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241] <?= $isSelected ? 'border-[#1f3a2e] bg-[#edf5f0]' : 'border-[#d8d2c6] bg-white hover:border-[#4d7358]' ?>"
                            >
                                <span class="text-sm font-semibold text-[#1c1f1d]"><?= e($variant->variantName) ?></span>
                                <span class="mt-1 flex w-full items-center justify-between text-xs">
                                    <span class="font-medium text-[#1f3a2e]"><?= e($variant->formattedPrice()) ?></span>
                                    <span class="<?= $inStock ? 'text-[#2e5241]' : 'text-[#8b2c24]' ?>">
                                        <?= $inStock ? $available . ' left' : 'Unavailable' ?>
                                    </span>
                                </span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="mt-5 rounded-xl bg-[#f5f3ee] p-4">
                    <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-[#5d6560]">Specifications</h2>
                    <dl id="selected-variant-attributes" class="mt-2.5 grid gap-2 sm:grid-cols-2 text-sm">
                        <?php foreach ($defaultVariant->attributes as $key => $val): ?>
                            <div class="flex justify-between gap-2 sm:block">
                                <dt class="text-xs text-[#6a726d]"><?= e(ucwords(str_replace('_', ' ', (string) $key))) ?></dt>
                                <dd class="font-medium text-[#1c1f1d]"><?= e(is_bool($val) ? ($val ? 'Yes' : 'No') : (string) $val) ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            <?php else: ?>
                <div class="mt-6 rounded-xl border border-[#e8e3d9] bg-[#f5f3ee] p-4 text-sm text-[#525a55]">
                    No active variants are currently available for this product.
                </div>
            <?php endif; ?>

            <div class="mt-7 space-y-4">
                <?php if ($variants !== []): ?>
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="sm:w-36">
                            <label for="product-quantity" class="block text-xs font-semibold uppercase tracking-[0.14em] text-[#5d6560]">Quantity</label>
                            <div class="mt-1.5 inline-flex w-full items-center rounded-xl border border-[#cfc8ba] bg-white overflow-hidden">
                                <button
                                    type="button"
                                    id="qty-decrease"
                                    aria-label="Decrease quantity"
                                    class="px-3.5 py-2.5 text-base font-semibold text-[#1f3a2e] hover:bg-[#f5f3ee] disabled:opacity-40 transition"
                                >−</button>
                                <input
                                    id="product-quantity"
                                    type="number"
                                    min="1"
                                    max="<?= max(1, min(99, $initialStockCount)) ?>"
                                    value="1"
                                    inputmode="numeric"
                                    aria-label="Quantity"
                                    class="w-full border-0 text-center text-sm font-semibold text-[#1c1f1d] focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                >
                                <button
                                    type="button"
                                    id="qty-increase"
                                    aria-label="Increase quantity"
                                    class="px-3.5 py-2.5 text-base font-semibold text-[#1f3a2e] hover:bg-[#f5f3ee] disabled:opacity-40 transition"
                                >+</button>
                            </div>
                        </div>

                        <button
                            id="add-to-cart-button"
                            type="button"
                            data-add-to-cart
                            data-variant-id="<?= $defaultVariant !== null ? $defaultVariant->id : '' ?>"
                            <?= !$initialInStock ? 'disabled aria-disabled="true"' : '' ?>
                            class="flex-1 rounded-xl bg-[#1f3a2e] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2e5241] disabled:cursor-not-allowed disabled:opacity-60 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241] focus-visible:ring-offset-2"
                        >
                            <?= $initialInStock ? 'Add to Cart' : 'Currently Out of Stock' ?>
                        </button>
                    </div>
                <?php else: ?>
                    <button
                        id="add-to-cart-button"
                        type="button"
                        disabled
                        aria-disabled="true"
                        class="w-full rounded-xl bg-[#1f3a2e] px-5 py-3.5 text-sm font-semibold text-white opacity-60 cursor-not-allowed"
                    >
                        Unavailable
                    </button>
                <?php endif; ?>

                <div
                    id="add-to-cart-feedback"
                    role="status"
                    aria-live="polite"
                    class="hidden rounded-xl border px-4 py-3 text-sm font-medium"
                ></div>

                <p class="text-center text-xs text-[#6a726d]">
                    All prices and stock levels are verified server-side from MySQL when you update your cart.
                </p>
            </div>
        </div>
    </div>
</section>
