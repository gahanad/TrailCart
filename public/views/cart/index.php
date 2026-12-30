<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\Cart;

/** @var Cart $cart */
$initialCart = isset($cart) && $cart instanceof Cart ? $cart : new Cart();
$isGuest = !auth_check();
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-14" data-cart-page>
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 border-b border-[#ddd7cb] pb-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Your Pack</p>
            <h1 class="mt-2 font-display text-3xl sm:text-4xl font-bold tracking-tight text-[#1f3a2e]">Shopping Cart</h1>
            <p class="mt-2 text-sm text-[#525a55]">
                <?php if ($isGuest): ?>
                    Saved in your browser session. <a href="/login" class="font-semibold text-[#1f3a2e] underline decoration-[#c47d3b] underline-offset-4">Sign in</a> to sync your cart to your account.
                <?php else: ?>
                    Synced securely to your TrailCart account.
                <?php endif; ?>
            </p>
        </div>

        <button
            id="cart-clear-button"
            type="button"
            class="<?= $initialCart->isEmpty() ? 'hidden ' : '' ?>inline-flex items-center justify-center rounded-lg border border-[#c56f66] px-4 py-2 text-sm font-medium text-[#8b2c24] hover:bg-[#fdf2f1] disabled:opacity-50 transition"
        >
            Clear Cart
        </button>
    </div>

    <div
        id="cart-feedback"
        role="status"
        aria-live="polite"
        class="hidden mt-6 rounded-xl border px-4 py-3 text-sm font-medium"
    ></div>

    <div
        id="cart-warnings"
        role="alert"
        class="<?= $initialCart->warnings === [] ? 'hidden ' : '' ?>mt-6 rounded-xl border border-[#e3c29b] bg-[#fcf6ed] px-4 py-3 text-sm text-[#7a4b17]"
    >
        <?php if ($initialCart->warnings !== []): ?>
            <p class="font-semibold">Please review your cart:</p>
            <ul class="mt-1 list-disc pl-5 space-y-0.5">
                <?php foreach ($initialCart->warnings as $warning): ?>
                    <li><?= e($warning) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div id="cart-loading" class="hidden mt-8 rounded-2xl border border-[#ddd7cb] bg-white p-10 text-center text-sm text-[#525a55] shadow-sm">
        Updating your cart…
    </div>

    <div
        id="cart-empty"
        class="<?= !$initialCart->isEmpty() ? 'hidden ' : '' ?>mt-10 rounded-2xl border border-[#ddd7cb] bg-white px-6 py-16 text-center shadow-sm"
    >
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-[#e8e3d9] text-[#1f3a2e]">
            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="9" cy="21" r="1"/>
                <circle cx="20" cy="21" r="1"/>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
            </svg>
        </div>
        <h2 class="mt-5 font-display text-2xl font-bold text-[#1f3a2e]">Your cart is empty</h2>
        <p class="mt-2 text-sm text-[#525a55]">Explore our backpacks, lanterns, and insulated bottles to start packing.</p>
        <a
            href="/products"
            class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#2e5241] transition"
        >
            Continue Shopping
        </a>
    </div>

    <div id="cart-content" class="<?= $initialCart->isEmpty() ? 'hidden ' : '' ?>mt-8 grid gap-8 lg:grid-cols-12 lg:items-start">
        <div id="cart-items-list" class="space-y-4 lg:col-span-8">
            <?php foreach ($initialCart->items as $item): ?>
                <article
                    data-cart-item
                    data-variant-id="<?= $item->variantId ?>"
                    class="flex flex-col sm:flex-row gap-5 rounded-2xl border border-[#ddd7cb] bg-white p-5 shadow-sm"
                >
                    <a
                        href="<?= $item->productSlug !== '' ? '/products/' . e($item->productSlug) : '/products' ?>"
                        class="block h-28 w-full sm:w-36 shrink-0 overflow-hidden rounded-xl bg-[#e8e3d9]"
                    >
                        <img
                            src="<?= e($item->imageUrl) ?>"
                            alt="<?= e($item->productName . ' — ' . $item->variantName) ?>"
                            width="144"
                            height="108"
                            loading="lazy"
                            decoding="async"
                            class="h-full w-full object-cover"
                        >
                    </a>

                    <div class="flex flex-1 flex-col justify-between gap-4">
                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-[#5d6560]"><?= e($item->category !== '' ? $item->category : 'Trail Gear') ?></p>
                                <h2 class="mt-0.5 font-display text-lg font-bold text-[#1f3a2e]">
                                    <?php if ($item->productSlug !== ''): ?>
                                        <a href="/products/<?= e($item->productSlug) ?>" class="hover:underline underline-offset-2"><?= e($item->productName) ?></a>
                                    <?php else: ?>
                                        <?= e($item->productName) ?>
                                    <?php endif; ?>
                                </h2>
                                <p class="mt-0.5 text-sm text-[#4a524d]"><?= e($item->variantName) ?></p>
                                <p class="mt-1 font-mono text-xs text-[#6a726d]">SKU: <?= e($item->sku) ?></p>
                            </div>

                            <div class="sm:text-right">
                                <p class="text-xs text-[#6a726d]">Unit Price</p>
                                <p class="font-semibold text-[#1c1f1d]"><?= e($item->unitPriceFormatted()) ?></p>
                            </div>
                        </div>

                        <?php if ($item->stockIssue !== null): ?>
                            <p class="rounded-lg bg-[#fdf2f1] px-3 py-1.5 text-xs font-semibold text-[#8b2c24]">
                                <?php
                                echo match ($item->stockIssue) {
                                    'inactive_product', 'inactive_variant', 'missing_variant' => 'This item is no longer available.',
                                    'out_of_stock' => 'Currently out of stock.',
                                    'insufficient_stock' => 'Only ' . $item->availableStock . ' unit(s) currently available.',
                                    default => 'Availability issue.',
                                };
                                ?>
                            </p>
                        <?php endif; ?>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#efeae1] pt-3">
                            <div class="flex items-center gap-3">
                                <div class="inline-flex items-center rounded-lg border border-[#cfc8ba] bg-white overflow-hidden">
                                    <button
                                        type="button"
                                        data-qty-step="-1"
                                        data-variant-id="<?= $item->variantId ?>"
                                        aria-label="Decrease quantity for <?= e($item->productName) ?>"
                                        class="px-3 py-1.5 text-sm font-semibold text-[#1f3a2e] hover:bg-[#f5f3ee] disabled:opacity-40 transition"
                                    >−</button>
                                    <input
                                        type="number"
                                        min="1"
                                        max="99"
                                        value="<?= $item->quantity ?>"
                                        data-qty-input
                                        data-variant-id="<?= $item->variantId ?>"
                                        aria-label="Quantity for <?= e($item->productName) ?>"
                                        class="w-12 border-0 text-center text-sm font-semibold text-[#1c1f1d] focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    >
                                    <button
                                        type="button"
                                        data-qty-step="1"
                                        data-variant-id="<?= $item->variantId ?>"
                                        aria-label="Increase quantity for <?= e($item->productName) ?>"
                                        class="px-3 py-1.5 text-sm font-semibold text-[#1f3a2e] hover:bg-[#f5f3ee] disabled:opacity-40 transition"
                                    >+</button>
                                </div>

                                <button
                                    type="button"
                                    data-remove-item
                                    data-variant-id="<?= $item->variantId ?>"
                                    class="text-xs font-semibold text-[#8b2c24] hover:underline disabled:opacity-50"
                                >
                                    Remove
                                </button>
                            </div>

                            <div class="text-right">
                                <p class="text-xs text-[#6a726d]">Item Subtotal</p>
                                <p class="font-display text-lg font-bold text-[#1c1f1d]"><?= e($item->lineTotalFormatted()) ?></p>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <aside class="rounded-2xl border border-[#ddd7cb] bg-white p-6 shadow-sm lg:col-span-4 lg:sticky lg:top-24">
            <h2 class="font-display text-xl font-bold text-[#1f3a2e]">Order Summary</h2>

            <dl class="mt-5 space-y-3 border-b border-[#efeae1] pb-5 text-sm">
                <div class="flex items-center justify-between">
                    <dt class="text-[#525a55]">Items (<span id="cart-summary-count"><?= $initialCart->itemCount ?></span>)</dt>
                    <dd id="cart-summary-subtotal" class="font-medium text-[#1c1f1d]"><?= e($initialCart->subtotalFormatted()) ?></dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-[#525a55]">Currency</dt>
                    <dd class="font-medium text-[#1c1f1d]"><?= e($initialCart->currency) ?></dd>
                </div>
            </dl>

            <div class="mt-5 flex items-baseline justify-between">
                <span class="text-base font-semibold text-[#1c1f1d]">Total</span>
                <span id="cart-summary-total" class="font-display text-2xl font-bold text-[#1f3a2e]"><?= e($initialCart->totalFormatted()) ?></span>
            </div>

            <div class="mt-6 space-y-3">
                <a
                    href="/checkout"
                    class="inline-flex w-full items-center justify-center rounded-xl bg-[#c47d3b] px-5 py-3 text-sm font-semibold text-white hover:bg-[#b06d2e] transition"
                >
                    Proceed to Checkout
                </a>
                <a
                    href="/products"
                    class="inline-flex w-full items-center justify-center rounded-xl border border-[#1f3a2e] px-5 py-3 text-sm font-semibold text-[#1f3a2e] hover:bg-[#e8e3d9] transition"
                >
                    Continue Shopping
                </a>
                <p class="text-center text-xs text-[#6a726d]">
                    All totals are calculated server-side from authoritative MySQL prices.
                </p>
            </div>
        </aside>
    </div>
</section>
