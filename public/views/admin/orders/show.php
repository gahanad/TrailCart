<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Models\CartItem;
use TrailCart\Services\CartService;

/** @var array<string, mixed> $order */
/** @var list<array<string, mixed>> $items */
/** @var list<array<string, mixed>> $payments */
/** @var list<array<string, mixed>> $reservations */
/** @var list<array<string, mixed>> $history */
/** @var list<string> $allowedStatuses */
$activeAdminTab = 'orders';
$totalFormatted = CartItem::formatInr(CartService::decimalToPaise((string) $order['total_amount']));
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>

    <div class="mb-4">
        <a href="/admin/orders" class="text-sm font-medium text-[#1f3a2e] hover:underline">&larr; Back to Orders</a>
    </div>

    <div class="rounded-2xl border border-[#ddd7cb] bg-white p-6 sm:p-8 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 border-b border-[#e8e3d9] pb-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Order Details</p>
                <h1 class="mt-1 font-display text-2xl sm:text-3xl font-bold text-[#1f3a2e] font-mono"><?= e((string) $order['order_number']) ?></h1>
                <p class="mt-1 text-xs text-[#6a726d]">Created: <?= e((string) $order['created_at']) ?> &middot; Updated: <?= e((string) $order['updated_at']) ?></p>
            </div>
            <div class="flex flex-wrap gap-2">
                <span class="rounded-full bg-[#f5f3ee] border border-[#d8d2c6] px-3 py-1 text-xs font-semibold uppercase text-[#1c1f1d]">Payment: <?= e((string) $order['payment_status']) ?></span>
                <span class="rounded-full px-3 py-1 text-xs font-semibold uppercase <?= (string) $order['order_status'] === 'manual_resolution' ? 'bg-[#fdf2f1] border border-[#e6b9b4] text-[#8b2c24]' : 'bg-[#edf5f0] border border-[#b9d4c2] text-[#1f3a2e]' ?>">Order: <?= e((string) $order['order_status']) ?></span>
            </div>
        </div>

        <?php if ((string) $order['order_status'] === 'manual_resolution'): ?>
            <div role="alert" class="mt-6 rounded-xl border border-[#e6b9b4] bg-[#fdf2f1] px-4 py-3 text-sm text-[#8b2c24]">
                <strong>Manual Resolution Required:</strong> A verified payment was captured after the inventory reservation expired and sufficient stock could not be re-allocated automatically. Review the payment and reservation tables below before taking action. (Refund processing is out of scope in this step.)
            </div>
        <?php endif; ?>

        <div class="mt-6 grid gap-5 sm:grid-cols-2">
            <div class="rounded-xl bg-[#f5f3ee] p-4">
                <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-[#5d6560]">Customer Account</h2>
                <p class="mt-2 font-semibold text-[#1c1f1d]"><?= e((string) $order['customer_name']) ?></p>
                <p class="text-sm text-[#4a524d]"><?= e((string) $order['customer_email']) ?></p>
                <p class="mt-1 text-xs text-[#6a726d]">Account status: <?= ((int) $order['customer_is_active'] === 1) ? 'Active' : 'Inactive' ?></p>
            </div>
            <div class="rounded-xl bg-[#f5f3ee] p-4">
                <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-[#5d6560]">Delivery Address Snapshot</h2>
                <p class="mt-2 font-semibold text-[#1c1f1d]"><?= e((string) ($order['shipping_name'] ?? '')) ?></p>
                <p class="text-sm text-[#4a524d]"><?= e((string) ($order['shipping_phone'] ?? '')) ?></p>
                <p class="mt-1 text-sm text-[#4a524d]">
                    <?= e((string) ($order['shipping_address_line'] ?? '')) ?><br>
                    <?= e((string) ($order['shipping_city'] ?? '')) ?>, <?= e((string) ($order['shipping_state'] ?? '')) ?> <?= e((string) ($order['shipping_postal_code'] ?? '')) ?>
                </p>
            </div>
        </div>

        <h2 class="mt-8 font-display text-lg font-bold text-[#1f3a2e]">Order Items (Historical Snapshots — Read-Only)</h2>
        <div class="mt-3 overflow-x-auto rounded-xl border border-[#e8e3d9]">
            <table class="min-w-full divide-y divide-[#e8e3d9] text-sm">
                <thead class="bg-[#f5f3ee] text-left text-xs font-semibold uppercase tracking-wider text-[#5d6560]">
                    <tr>
                        <th class="px-4 py-3">Product &amp; Variant</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3 text-right">Qty</th>
                        <th class="px-4 py-3 text-right">Unit Price</th>
                        <th class="px-4 py-3 text-right">Line Subtotal</th>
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
                            <td class="px-4 py-3 text-right"><?= (int) $item['quantity'] ?></td>
                            <td class="px-4 py-3 text-right"><?= e(CartItem::formatInr(CartService::decimalToPaise((string) $item['unit_price']))) ?></td>
                            <td class="px-4 py-3 text-right font-semibold"><?= e(CartItem::formatInr(CartService::decimalToPaise((string) $item['line_total']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-[#f5f3ee]">
                    <tr>
                        <td colspan="4" class="px-4 py-3 text-right font-semibold">Order Total</td>
                        <td class="px-4 py-3 text-right font-display text-lg font-bold text-[#1f3a2e]"><?= e($totalFormatted) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="mt-8 grid gap-6 lg:grid-cols-2">
            <div>
                <h2 class="font-display text-lg font-bold text-[#1f3a2e]">Payments (Read-Only)</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-[#e8e3d9]">
                    <table class="min-w-full divide-y divide-[#e8e3d9] text-xs">
                        <thead class="bg-[#f5f3ee] text-left font-semibold uppercase text-[#5d6560]">
                            <tr>
                                <th class="px-3 py-2.5">Gateway IDs</th>
                                <th class="px-3 py-2.5">Amount</th>
                                <th class="px-3 py-2.5">Status</th>
                                <th class="px-3 py-2.5">Verified</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#efeae1]">
                            <?php if ($payments === []): ?>
                                <tr><td colspan="4" class="px-3 py-4 text-center text-[#525a55]">No payment attempts recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($payments as $p): ?>
                                    <tr>
                                        <td class="px-3 py-2.5 font-mono">
                                            <div>Ord: <?= e((string) ($p['gateway_order_id'] ?? '—')) ?></div>
                                            <div>Pay: <?= e((string) ($p['gateway_payment_id'] ?? '—')) ?></div>
                                        </td>
                                        <td class="px-3 py-2.5"><?= e(CartItem::formatInr(CartService::decimalToPaise((string) $p['amount']))) ?></td>
                                        <td class="px-3 py-2.5 font-semibold uppercase"><?= e((string) $p['status']) ?></td>
                                        <td class="px-3 py-2.5"><?= ((int) $p['signature_verified'] === 1) ? 'Yes' : 'No' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <h2 class="font-display text-lg font-bold text-[#1f3a2e]">Stock Reservations (Read-Only)</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-[#e8e3d9]">
                    <table class="min-w-full divide-y divide-[#e8e3d9] text-xs">
                        <thead class="bg-[#f5f3ee] text-left font-semibold uppercase text-[#5d6560]">
                            <tr>
                                <th class="px-3 py-2.5">SKU</th>
                                <th class="px-3 py-2.5 text-right">Qty</th>
                                <th class="px-3 py-2.5">Status</th>
                                <th class="px-3 py-2.5">Expires</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#efeae1]">
                            <?php if ($reservations === []): ?>
                                <tr><td colspan="4" class="px-3 py-4 text-center text-[#525a55]">No reservations recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($reservations as $r): ?>
                                    <tr>
                                        <td class="px-3 py-2.5 font-mono"><?= e((string) $r['sku']) ?></td>
                                        <td class="px-3 py-2.5 text-right"><?= (int) $r['quantity'] ?></td>
                                        <td class="px-3 py-2.5 font-semibold uppercase"><?= e((string) $r['status']) ?></td>
                                        <td class="px-3 py-2.5 whitespace-nowrap"><?= e((string) $r['expires_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="mt-8 border-t border-[#e8e3d9] pt-6">
            <h2 class="font-display text-lg font-bold text-[#1f3a2e]">Update Order Status</h2>
            <p class="mt-1 text-xs text-[#6a726d]">Only valid workflow transitions are permitted. Payment status is strictly controlled by verified gateway/webhook events and cannot be edited here.</p>

            <?php if ($allowedStatuses === []): ?>
                <p class="mt-4 rounded-xl bg-[#f5f3ee] px-4 py-3 text-sm text-[#525a55]">No further administrative transitions are permitted from <strong><?= e((string) $order['order_status']) ?></strong>.</p>
            <?php else: ?>
                <form method="POST" action="/admin/orders/<?= (int) $order['id'] ?>/status" class="mt-4 grid gap-3 sm:grid-cols-3">
                    <?= csrf_field() ?>
                    <div>
                        <label for="order_status" class="block text-xs font-medium text-[#5d6560]">Target Status</label>
                        <select id="order_status" name="order_status" required class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                            <?php foreach ($allowedStatuses as $st): ?>
                                <option value="<?= e($st) ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="note" class="block text-xs font-medium text-[#5d6560]">Audit Note (optional)</label>
                        <input id="note" name="note" type="text" maxlength="255" placeholder="e.g. Dispatched via courier" class="mt-1 w-full rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" class="w-full rounded-lg bg-[#1f3a2e] px-4 py-2 text-sm font-semibold text-white hover:bg-[#2e5241] transition">Apply Transition</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <div class="mt-8 border-t border-[#e8e3d9] pt-6">
            <h2 class="font-display text-lg font-bold text-[#1f3a2e]">Status Audit History</h2>
            <?php if ($history === []): ?>
                <p class="mt-2 text-sm text-[#525a55]">No manual status changes recorded yet.</p>
            <?php else: ?>
                <ul class="mt-3 space-y-2 text-sm">
                    <?php foreach ($history as $h): ?>
                        <li class="rounded-lg bg-[#f5f3ee] px-4 py-2.5 flex flex-wrap justify-between gap-2">
                            <span>
                                <strong><?= e((string) $h['old_status']) ?></strong> &rarr; <strong><?= e((string) $h['new_status']) ?></strong>
                                by <?= e((string) ($h['admin_name'] ?? 'Admin')) ?>
                                <?php if (!empty($h['note'])): ?>
                                    — <span class="text-[#4a524d]"><?= e((string) $h['note']) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="text-xs text-[#6a726d]"><?= e((string) $h['created_at']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</section>
