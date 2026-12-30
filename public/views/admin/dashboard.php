<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

/** @var array{id: int, name: string, email: string, role: string}|null $user */
$adminUser = is_array($user ?? null) ? $user : auth_user();
/** @var array<string, int> $metrics */
$m = isset($metrics) && is_array($metrics) ? $metrics : [];
$activeAdminTab = 'dashboard';
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require __DIR__ . '/_nav.php'; ?>

    <div class="rounded-2xl border border-[#ddd7cb] bg-white p-6 sm:p-8 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-[#e8e3d9] pb-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Operations Console</p>
                <h1 class="mt-2 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Welcome to TrailCart Admin</h1>
                <p class="mt-1 text-sm text-[#525a55]">Signed in as <?= e($adminUser['name'] ?? '') ?> (<?= e($adminUser['email'] ?? '') ?>).</p>
            </div>
            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-[#b9d4c2] bg-[#edf5f0] px-3.5 py-1 text-xs font-semibold uppercase tracking-wider text-[#1f3a2e]">
                <span class="h-2 w-2 rounded-full bg-[#2e5241]"></span>
                Role: <?= e($adminUser['role'] ?? 'admin') ?>
            </span>
        </div>

        <h2 class="mt-6 text-xs font-semibold uppercase tracking-[0.18em] text-[#5d6560]">Order Summary</h2>
        <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <a href="/admin/orders" class="rounded-xl border border-[#e8e3d9] bg-[#f5f3ee] p-4 hover:border-[#2e5241] transition">
                <p class="text-xs font-medium text-[#5d6560]">Total Orders</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#1f3a2e]"><?= (int) ($m['total_orders'] ?? 0) ?></p>
            </a>
            <a href="/admin/orders?order_status=pending" class="rounded-xl border border-[#e3c29b] bg-[#fcf6ed] p-4 hover:border-[#c47d3b] transition">
                <p class="text-xs font-medium text-[#7a4b17]">Pending</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#7a4b17]"><?= (int) ($m['pending_orders'] ?? 0) ?></p>
            </a>
            <a href="/admin/orders?order_status=confirmed" class="rounded-xl border border-[#b9d4c2] bg-[#edf5f0] p-4 hover:border-[#2e5241] transition">
                <p class="text-xs font-medium text-[#1f3a2e]">Confirmed</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#1f3a2e]"><?= (int) ($m['confirmed_orders'] ?? 0) ?></p>
            </a>
            <a href="/admin/orders?order_status=cancelled" class="rounded-xl border border-[#ddd7cb] bg-[#f1ece4] p-4 hover:border-[#8a7f70] transition">
                <p class="text-xs font-medium text-[#5d554b]">Cancelled</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#4a433b]"><?= (int) ($m['cancelled_orders'] ?? 0) ?></p>
            </a>
            <a href="/admin/orders?order_status=manual_resolution" class="rounded-xl border border-[#e6b9b4] bg-[#fdf2f1] p-4 hover:border-[#8b2c24] transition">
                <p class="text-xs font-medium text-[#8b2c24]">Manual Resolution</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#8b2c24]"><?= (int) ($m['manual_resolution_orders'] ?? 0) ?></p>
            </a>
        </div>

        <h2 class="mt-7 text-xs font-semibold uppercase tracking-[0.18em] text-[#5d6560]">Payments &amp; Reservations</h2>
        <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <a href="/admin/payments?status=captured" class="rounded-xl border border-[#b9d4c2] bg-white p-4 hover:border-[#2e5241] transition">
                <p class="text-xs font-medium text-[#5d6560]">Successful Payments</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#1f3a2e]"><?= (int) ($m['successful_payments'] ?? 0) ?></p>
            </a>
            <a href="/admin/payments?status=failed" class="rounded-xl border border-[#e6b9b4] bg-white p-4 hover:border-[#8b2c24] transition">
                <p class="text-xs font-medium text-[#5d6560]">Failed Payments</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#8b2c24]"><?= (int) ($m['failed_payments'] ?? 0) ?></p>
            </a>
            <a href="/admin/reservations?status=active" class="rounded-xl border border-[#e3c29b] bg-white p-4 hover:border-[#c47d3b] transition">
                <p class="text-xs font-medium text-[#5d6560]">Active Reservations</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#7a4b17]"><?= (int) ($m['active_reservations'] ?? 0) ?></p>
            </a>
            <a href="/admin/reservations?status=expired" class="rounded-xl border border-[#ddd7cb] bg-white p-4 hover:border-[#8a7f70] transition">
                <p class="text-xs font-medium text-[#5d6560]">Expired Reservations</p>
                <p class="mt-1 font-display text-2xl font-bold text-[#4a433b]"><?= (int) ($m['expired_reservations'] ?? 0) ?></p>
            </a>
        </div>

        <div class="mt-8 flex flex-wrap items-center gap-3 border-t border-[#e8e3d9] pt-6">
            <a href="/admin/orders" class="rounded-lg bg-[#1f3a2e] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#2e5241] transition">View Orders</a>
            <a href="/admin/inventory" class="rounded-lg bg-[#c47d3b] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#b06d2e] transition">Monitor Inventory</a>
            <a href="/admin/products" class="rounded-lg border border-[#1f3a2e] px-4 py-2.5 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Manage Products</a>
            <a href="/admin/webhooks" class="rounded-lg border border-[#cfc8ba] px-4 py-2.5 text-sm font-medium text-[#4a524d] hover:bg-[#f5f3ee] transition">Webhook Logs</a>
        </div>
    </div>
</section>
