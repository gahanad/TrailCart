<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

/** @var array{id: int, name: string, email: string, role: string}|null $user */
$adminUser = is_array($user ?? null) ? $user : auth_user();
?>
<section class="mx-auto max-w-5xl px-4 sm:px-6 py-12 sm:py-16">
    <div class="rounded-2xl border border-[#ddd7cb] bg-white p-8 sm:p-10 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-[#e8e3d9] pb-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Administration</p>
                <h1 class="mt-2 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Welcome to TrailCart Admin</h1>
                <p class="mt-2 text-sm text-[#525a55]">Authorized administrator workspace (Step 2 foundation).</p>
            </div>
            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-[#b9d4c2] bg-[#edf5f0] px-3.5 py-1 text-xs font-semibold uppercase tracking-wider text-[#1f3a2e]">
                <span class="h-2 w-2 rounded-full bg-[#2e5241]"></span>
                Role: <?= e($adminUser['role'] ?? 'admin') ?>
            </span>
        </div>

        <dl class="mt-6 grid gap-4 sm:grid-cols-2">
            <div class="rounded-xl bg-[#f5f3ee] p-4">
                <dt class="text-xs font-medium uppercase tracking-wider text-[#5d6560]">Administrator</dt>
                <dd class="mt-1 text-sm font-semibold text-[#1c1f1d]"><?= e($adminUser['name'] ?? '') ?></dd>
            </div>
            <div class="rounded-xl bg-[#f5f3ee] p-4">
                <dt class="text-xs font-medium uppercase tracking-wider text-[#5d6560]">Email</dt>
                <dd class="mt-1 text-sm font-semibold text-[#1c1f1d]"><?= e($adminUser['email'] ?? '') ?></dd>
            </div>
        </dl>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            <a href="/admin/products" class="inline-flex items-center justify-center rounded-lg bg-[#c47d3b] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#b06d2e] transition">Manage Products</a>
            <a href="/" class="inline-flex items-center justify-center rounded-lg border border-[#1f3a2e] px-4 py-2.5 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Back to Storefront</a>
            <form method="POST" action="/logout" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">
                    Sign Out
                </button>
            </form>
        </div>
    </div>
</section>
