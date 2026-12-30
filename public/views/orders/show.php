<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\CartItem;
use TrailCart\Services\CartService;

/** @var array<string, mixed>|null $order */
/** @var list<array<string, mixed>> $items */
/** @var array<string, mixed>|null $payment */
/** @var int|null $errorStatus */
/** @var string|null $errorMessage */
/** @var bool $gatewayConfigured */

if ($order === null):
    $code = (int) ($errorStatus ?? 404);
    ?>
    <section class="mx-auto max-w-2xl px-4 sm:px-6 py-20 text-center">
        <div class="rounded-2xl border border-[#ddd7cb] bg-white p-10 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Error <?= $code ?></p>
            <h1 class="mt-2 font-display text-3xl font-bold text-[#1f3a2e]"><?= $code === 403 ? 'Access Denied' : 'Order Not Found' ?></h1>
            <p class="mt-3 text-sm text-[#525a55]"><?= e($errorMessage ?? 'Unable to display this order.') ?></p>
            <a href="/products" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Browse Products</a>
        </div>
    </section>
    <?php
    return;
endif;

$paymentStatus = (string) ($order['payment_status'] ?? 'pending');
$orderStatus = (string) ($order['order_status'] ?? 'pending');
$totalFormatted = CartItem::formatInr(CartService::decimalToPaise((string) ($order['total_amount'] ?? '0.00')));
$canRetry = in_array($paymentStatus, ['pending', 'failed'], true) && (bool) ($gatewayConfigured ?? false);

$badgeClass = match ($paymentStatus) {
    'paid' => 'bg-[#edf5f0] text-[#1f3a2e] border-[#b9d4c2]',
    'authorized' => 'bg-[#eef4f8] text-[#1e4a63] border-[#b8d4e5]',
    'failed' => 'bg-[#fdf2f1] text-[#8b2c24] border-[#e6b9b4]',
    default => 'bg-[#fcf6ed] text-[#7a4b17] border-[#e3c29b]',
};
?>
<section class="mx-auto max-w-4xl px-4 sm:px-6 py-10 sm:py-14" data-order-page data-order-number="<?= e((string) $order['order_number']) ?>">
    <div class="rounded-2xl border border-[#ddd7cb] bg-white p-6 sm:p-10 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 border-b border-[#efeae1] pb-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Order Confirmation</p>
                <h1 class="mt-2 font-display text-2xl sm:text-3xl font-bold tracking-tight text-[#1f3a2e]">
                    <?php if ($paymentStatus === 'paid' && $orderStatus === 'manual_resolution'): ?>
                        Payment Received — Manual Fulfillment Review
                    <?php elseif ($paymentStatus === 'paid'): ?>
                        Payment Verified &amp; Order Confirmed
                    <?php elseif ($paymentStatus === 'authorized'): ?>
                        Payment Authorized — Awaiting Capture
                    <?php elseif ($paymentStatus === 'failed'): ?>
                        Payment Failed
                    <?php elseif ($orderStatus === 'cancelled'): ?>
                        Order Reservation Expired
                    <?php else: ?>
                        Order Created — Payment Pending
                    <?php endif; ?>
                </h1>
                <p class="mt-2 text-sm text-[#525a55]">
                    Order Reference: <strong class="font-mono text-[#1c1f1d]"><?= e((string) $order['order_number']) ?></strong>
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-wider <?= $badgeClass ?>">
                    Payment: <?= e($paymentStatus) ?>
                </span>
                <span class="inline-flex items-center rounded-full border border-[#d8d2c6] bg-[#f5f3ee] px-3 py-1 text-xs font-semibold uppercase tracking-wider text-[#1c1f1d]">
                    Order: <?= e($orderStatus) ?>
                </span>
            </div>
        </div>

        <div
            id="order-payment-feedback"
            role="status"
            aria-live="polite"
            class="hidden mt-6 rounded-xl border px-4 py-3 text-sm font-medium"
        ></div>

        <?php if ($orderStatus === 'manual_resolution'): ?>
            <div role="alert" class="mt-6 rounded-xl border border-[#e3c29b] bg-[#fcf6ed] px-4 py-3 text-sm text-[#7a4b17]">
                Your payment was verified successfully, but stock ran out after your reservation expired. Our team has flagged this order for manual fulfillment or a full refund — your payment is safely recorded.
            </div>
        <?php endif; ?>

        <div class="mt-6 grid gap-6 sm:grid-cols-2">
            <div class="rounded-xl bg-[#f5f3ee] p-4">
                <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-[#5d6560]">Delivery Snapshot</h2>
                <p class="mt-2 text-sm font-semibold text-[#1c1f1d]"><?= e((string) ($order['shipping_name'] ?? '')) ?></p>
                <p class="text-sm text-[#4a524d]"><?= e((string) ($order['shipping_phone'] ?? '')) ?></p>
                <p class="mt-1 text-sm text-[#4a524d]">
                    <?= e((string) ($order['shipping_address_line'] ?? '')) ?><br>
                    <?= e((string) ($order['shipping_city'] ?? '')) ?>, <?= e((string) ($order['shipping_state'] ?? '')) ?> <?= e((string) ($order['shipping_postal_code'] ?? '')) ?>
                </p>
            </div>

            <div class="rounded-xl bg-[#f5f3ee] p-4">
                <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-[#5d6560]">Payment Record</h2>
                <dl class="mt-2 space-y-1.5 text-sm">
                    <div class="flex justify-between gap-2">
                        <dt class="text-[#5d6560]">Amount</dt>
                        <dd class="font-semibold text-[#1c1f1d]"><?= e($totalFormatted) ?> (<?= e((string) ($order['currency'] ?? 'INR')) ?>)</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-[#5d6560]">Razorpay Order</dt>
                        <dd class="font-mono text-xs text-[#1c1f1d]"><?= e((string) ($payment['gateway_order_id'] ?? 'Not initialized')) ?></dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-[#5d6560]">Razorpay Payment</dt>
                        <dd class="font-mono text-xs text-[#1c1f1d]"><?= e((string) ($payment['gateway_payment_id'] ?? 'Pending')) ?></dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-[#5d6560]">Signature Verified</dt>
                        <dd class="font-medium text-[#1c1f1d]"><?= ((int) ($payment['signature_verified'] ?? 0) === 1) ? 'Yes' : 'No' ?></dd>
                    </div>
                </dl>
            </div>
        </div>

        <h2 class="mt-8 font-display text-lg font-bold text-[#1f3a2e]">Items</h2>
        <div class="mt-3 overflow-x-auto rounded-xl border border-[#e8e3d9]">
            <table class="min-w-full divide-y divide-[#e8e3d9] text-sm">
                <thead class="bg-[#f5f3ee] text-left text-xs font-semibold uppercase tracking-wider text-[#5d6560]">
                    <tr>
                        <th class="px-4 py-3">Item</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3 text-right">Qty</th>
                        <th class="px-4 py-3 text-right">Unit Price</th>
                        <th class="px-4 py-3 text-right">Line Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#efeae1]">
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-[#1c1f1d]"><?= e((string) $item['product_name']) ?></p>
                                <?php if (!empty($item['variant_name'])): ?>
                                    <p class="text-xs text-[#525a55]"><?= e((string) $item['variant_name']) ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-[#6a726d]"><?= e((string) $item['sku']) ?></td>
                            <td class="px-4 py-3 text-right text-[#1c1f1d]"><?= (int) $item['quantity'] ?></td>
                            <td class="px-4 py-3 text-right text-[#4a524d]"><?= e(CartItem::formatInr(CartService::decimalToPaise((string) $item['unit_price']))) ?></td>
                            <td class="px-4 py-3 text-right font-semibold text-[#1c1f1d]"><?= e(CartItem::formatInr(CartService::decimalToPaise((string) $item['line_total']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-[#f5f3ee]">
                    <tr>
                        <td colspan="4" class="px-4 py-3 text-right font-semibold text-[#1c1f1d]">Total</td>
                        <td class="px-4 py-3 text-right font-display text-lg font-bold text-[#1f3a2e]"><?= e($totalFormatted) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            <?php if ($canRetry): ?>
                <button
                    id="retry-payment-button"
                    type="button"
                    data-retry-payment
                    data-order-number="<?= e((string) $order['order_number']) ?>"
                    class="rounded-xl bg-[#c47d3b] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#b06d2e] disabled:opacity-60 transition"
                >
                    Complete / Retry Payment
                </button>
            <?php endif; ?>
            <a
                href="/orders/<?= e((string) $order['order_number']) ?>"
                class="rounded-xl border border-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition"
            >
                Refresh Status
            </a>
            <a
                href="/products"
                class="rounded-xl border border-[#cfc8ba] px-5 py-2.5 text-sm font-medium text-[#4a524d] hover:bg-[#f5f3ee] transition"
            >
                Continue Shopping
            </a>
        </div>
    </div>
</section>

<?php if ($canRetry): ?>
    <script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>
<?php endif; ?>
