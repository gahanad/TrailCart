<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\Cart;

/** @var Cart $cart */
$checkoutCart = isset($cart) && $cart instanceof Cart ? $cart : new Cart();
/** @var bool $gatewayConfigured */
$isGatewayReady = (bool) ($gatewayConfigured ?? false);
/** @var array<string, string> $old */
$old = isset($old) && is_array($old) ? $old : [];
$canPay = !$checkoutCart->isEmpty() && !$checkoutCart->hasIssues;
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-14" data-checkout-page>
    <div class="border-b border-[#ddd7cb] pb-6">
        <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Step 5 &middot; Test Mode</p>
        <h1 class="mt-2 font-display text-3xl sm:text-4xl font-bold tracking-tight text-[#1f3a2e]">Checkout</h1>
        <p class="mt-2 text-sm text-[#525a55]">Review your travel gear and enter your delivery details. Payments run strictly in Razorpay TEST mode.</p>
    </div>

    <?php if (!$isGatewayReady): ?>
        <div role="alert" class="mt-6 rounded-xl border border-[#e3c29b] bg-[#fcf6ed] px-4 py-3 text-sm text-[#7a4b17]">
            <strong class="font-semibold">Razorpay TEST credentials not configured.</strong>
            Add <code class="font-mono text-xs">RAZORPAY_KEY_ID</code> (starting with <code class="font-mono text-xs">rzp_test_</code>) and <code class="font-mono text-xs">RAZORPAY_KEY_SECRET</code> to <code class="font-mono text-xs">.env</code> to complete test payments. Submitting the form will still validate delivery details and create your pending order.
        </div>
    <?php endif; ?>

    <div
        id="checkout-feedback"
        role="alert"
        aria-live="polite"
        class="hidden mt-6 rounded-xl border px-4 py-3 text-sm font-medium"
    ></div>

    <?php if ($checkoutCart->isEmpty()): ?>
        <div class="mt-10 rounded-2xl border border-[#ddd7cb] bg-white px-6 py-16 text-center shadow-sm">
            <h2 class="font-display text-2xl font-bold text-[#1f3a2e]">Your cart is empty</h2>
            <p class="mt-2 text-sm text-[#525a55]">Add gear to your cart before proceeding to checkout.</p>
            <a href="/products" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#2e5241] transition">Browse Products</a>
        </div>
    <?php else: ?>
        <?php if ($checkoutCart->hasIssues): ?>
            <div role="alert" class="mt-6 rounded-xl border border-[#e6b9b4] bg-[#fdf2f1] px-4 py-3 text-sm text-[#8b2c24]">
                <p class="font-semibold">Please resolve cart availability issues before paying:</p>
                <ul class="mt-1 list-disc pl-5 space-y-0.5">
                    <?php foreach ($checkoutCart->warnings as $warning): ?>
                        <li><?= e($warning) ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="/cart" class="mt-2 inline-block font-semibold underline underline-offset-2">Return to Cart</a>
            </div>
        <?php endif; ?>

        <div class="mt-8 grid gap-8 lg:grid-cols-12 lg:items-start">
            <form id="checkout-form" class="rounded-2xl border border-[#ddd7cb] bg-white p-6 sm:p-8 shadow-sm lg:col-span-7 space-y-5" novalidate>
                <h2 class="font-display text-xl font-bold text-[#1f3a2e]">Delivery Information</h2>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="shipping_name" class="block text-sm font-medium text-[#1c1f1d]">Full name</label>
                        <input
                            id="shipping_name"
                            name="shipping_name"
                            type="text"
                            required
                            maxlength="120"
                            autocomplete="name"
                            value="<?= e($old['shipping_name'] ?? '') ?>"
                            placeholder="Aarav Mehta"
                            class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                        <p data-field-error="shipping_name" class="hidden mt-1.5 text-xs font-medium text-[#8b2c24]"></p>
                    </div>

                    <div>
                        <label for="shipping_phone" class="block text-sm font-medium text-[#1c1f1d]">Phone number</label>
                        <input
                            id="shipping_phone"
                            name="shipping_phone"
                            type="tel"
                            required
                            maxlength="20"
                            autocomplete="tel"
                            value="<?= e($old['shipping_phone'] ?? '') ?>"
                            placeholder="+91 98765 43210"
                            class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                        <p data-field-error="shipping_phone" class="hidden mt-1.5 text-xs font-medium text-[#8b2c24]"></p>
                    </div>
                </div>

                <div>
                    <label for="shipping_address_line" class="block text-sm font-medium text-[#1c1f1d]">Address line</label>
                    <input
                        id="shipping_address_line"
                        name="shipping_address_line"
                        type="text"
                        required
                        maxlength="255"
                        autocomplete="street-address"
                        value="<?= e($old['shipping_address_line'] ?? '') ?>"
                        placeholder="42 Ridgeview Road, Indiranagar"
                        class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                    >
                    <p data-field-error="shipping_address_line" class="hidden mt-1.5 text-xs font-medium text-[#8b2c24]"></p>
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <label for="shipping_city" class="block text-sm font-medium text-[#1c1f1d]">City</label>
                        <input
                            id="shipping_city"
                            name="shipping_city"
                            type="text"
                            required
                            maxlength="100"
                            autocomplete="address-level2"
                            value="<?= e($old['shipping_city'] ?? '') ?>"
                            placeholder="Bengaluru"
                            class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                        <p data-field-error="shipping_city" class="hidden mt-1.5 text-xs font-medium text-[#8b2c24]"></p>
                    </div>

                    <div>
                        <label for="shipping_state" class="block text-sm font-medium text-[#1c1f1d]">State</label>
                        <input
                            id="shipping_state"
                            name="shipping_state"
                            type="text"
                            required
                            maxlength="100"
                            autocomplete="address-level1"
                            value="<?= e($old['shipping_state'] ?? '') ?>"
                            placeholder="Karnataka"
                            class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                        <p data-field-error="shipping_state" class="hidden mt-1.5 text-xs font-medium text-[#8b2c24]"></p>
                    </div>

                    <div>
                        <label for="shipping_postal_code" class="block text-sm font-medium text-[#1c1f1d]">Postal code</label>
                        <input
                            id="shipping_postal_code"
                            name="shipping_postal_code"
                            type="text"
                            required
                            maxlength="20"
                            autocomplete="postal-code"
                            value="<?= e($old['shipping_postal_code'] ?? '') ?>"
                            placeholder="560038"
                            class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] px-3.5 py-2.5 text-sm focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                        <p data-field-error="shipping_postal_code" class="hidden mt-1.5 text-xs font-medium text-[#8b2c24]"></p>
                    </div>
                </div>

                <div class="border-t border-[#efeae1] pt-5 space-y-3">
                    <button
                        id="pay-now-button"
                        type="submit"
                        <?= !$canPay ? 'disabled aria-disabled="true"' : '' ?>
                        class="w-full rounded-xl bg-[#1f3a2e] px-6 py-3.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2e5241] disabled:cursor-not-allowed disabled:opacity-60 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241] focus-visible:ring-offset-2"
                    >
                        Pay Now &middot; <?= e($checkoutCart->totalFormatted()) ?>
                    </button>
                    <p class="text-center text-xs text-[#6a726d]">
                        Authoritative order totals are recalculated server-side from MySQL. Payment is verified via HMAC-SHA256 before confirmation.
                    </p>
                </div>
            </form>

            <aside class="rounded-2xl border border-[#ddd7cb] bg-white p-6 shadow-sm lg:col-span-5 lg:sticky lg:top-24">
                <h2 class="font-display text-xl font-bold text-[#1f3a2e]">Order Summary</h2>

                <ul class="mt-5 divide-y divide-[#efeae1]">
                    <?php foreach ($checkoutCart->items as $item): ?>
                        <li class="flex gap-4 py-4 first:pt-0">
                            <img
                                src="<?= e($item->imageUrl) ?>"
                                alt="<?= e($item->productName . ' — ' . $item->variantName) ?>"
                                width="80"
                                height="64"
                                loading="lazy"
                                decoding="async"
                                class="h-16 w-20 shrink-0 rounded-lg object-cover bg-[#e8e3d9]"
                            >
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-sm text-[#1c1f1d]"><?= e($item->productName) ?></p>
                                <p class="text-xs text-[#4a524d]"><?= e($item->variantName) ?></p>
                                <p class="font-mono text-[11px] text-[#6a726d]">SKU: <?= e($item->sku) ?></p>
                                <p class="mt-1 text-xs text-[#525a55]"><?= $item->quantity ?> &times; <?= e($item->unitPriceFormatted()) ?></p>
                            </div>
                            <div class="text-right text-sm font-semibold text-[#1c1f1d] shrink-0">
                                <?= e($item->lineTotalFormatted()) ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <dl class="mt-4 space-y-2 border-t border-[#efeae1] pt-4 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-[#525a55]">Items (<?= $checkoutCart->itemCount ?>)</dt>
                        <dd class="font-medium text-[#1c1f1d]"><?= e($checkoutCart->subtotalFormatted()) ?></dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-[#525a55]">Currency</dt>
                        <dd class="font-medium text-[#1c1f1d]"><?= e($checkoutCart->currency) ?></dd>
                    </div>
                </dl>

                <div class="mt-4 flex items-baseline justify-between border-t border-[#efeae1] pt-4">
                    <span class="text-base font-semibold text-[#1c1f1d]">Final Total</span>
                    <span class="font-display text-2xl font-bold text-[#1f3a2e]"><?= e($checkoutCart->totalFormatted()) ?></span>
                </div>

                <a href="/cart" class="mt-5 inline-flex w-full items-center justify-center rounded-lg border border-[#cfc8ba] px-4 py-2 text-xs font-medium text-[#4a524d] hover:bg-[#f5f3ee] transition">
                    Edit Cart
                </a>
            </aside>
        </div>
    <?php endif; ?>
</section>

<script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>
