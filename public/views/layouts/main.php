<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

use TrailCart\Core\Session;

$pageTitle = isset($title) && is_string($title) ? $title : 'TrailCart';
$currentUser = auth_user();
$cartCount = cart_badge_count();
$flashSuccess = Session::getFlash('success');
$flashError = Session::getFlash('error');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        display: ['Plus Jakarta Sans', 'Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    }
                }
            }
        };
    </script>
</head>
<body class="min-h-screen bg-[#f5f3ee] text-[#1c1f1d] font-sans antialiased flex flex-col">
    <header class="border-b border-[#ddd7cb] bg-white/90 backdrop-blur sticky top-0 z-20">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 sm:px-6 py-4">
            <a href="/" class="flex items-center gap-2.5 group focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241] rounded-md">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#1f3a2e] text-[#f5f3ee] transition group-hover:bg-[#2e5241]">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m8 3 4 8 5-5 5 15H2L8 3z"/>
                    </svg>
                </span>
                <span class="font-display text-lg font-bold tracking-tight text-[#1f3a2e]">TrailCart</span>
            </a>

            <nav aria-label="Primary navigation" class="flex items-center gap-1.5 sm:gap-3">
                <a href="/" class="rounded-lg px-2.5 sm:px-3 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Home</a>
                <a href="/products" class="rounded-lg px-2.5 sm:px-3 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Products</a>
                <a href="/cart" class="relative inline-flex items-center gap-1.5 rounded-lg px-2.5 sm:px-3 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241]" aria-label="Shopping cart">
                    <svg class="h-4 w-4 sm:h-[18px] sm:w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="9" cy="21" r="1"/>
                        <circle cx="20" cy="21" r="1"/>
                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
                    </svg>
                    <span class="hidden sm:inline">Cart</span>
                    <span
                        data-cart-badge
                        class="inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-[#c47d3b] px-1.5 py-0.5 text-[11px] font-bold leading-none text-white"
                    ><?= $cartCount ?></span>
                </a>
                <?php if ($currentUser !== null): ?>
                    <?php if (is_admin()): ?>
                        <a href="/admin" class="rounded-lg px-2.5 sm:px-3 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Admin</a>
                    <?php endif; ?>
                    <span class="hidden md:inline text-sm text-[#4a524d]"><?= e($currentUser['name']) ?></span>
                    <form method="POST" action="/logout" class="inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="rounded-lg border border-[#1f3a2e] px-3 sm:px-3.5 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#1f3a2e] hover:text-white transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241]">
                            Sign Out
                        </button>
                    </form>
                <?php else: ?>
                    <a href="/login" class="rounded-lg px-2.5 sm:px-3.5 py-2 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Sign In</a>
                    <a href="/register" class="rounded-lg bg-[#1f3a2e] px-3 sm:px-4 py-2 text-sm font-medium text-white hover:bg-[#2e5241] transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241]">Create Account</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="flex-1">
        <?php if (is_string($flashSuccess) && $flashSuccess !== ''): ?>
            <div class="mx-auto max-w-6xl px-4 sm:px-6 pt-5">
                <div role="status" class="rounded-xl border border-[#b9d4c2] bg-[#edf5f0] px-4 py-3 text-sm font-medium text-[#1f3a2e]">
                    <?= e($flashSuccess) ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (is_string($flashError) && $flashError !== ''): ?>
            <div class="mx-auto max-w-6xl px-4 sm:px-6 pt-5">
                <div role="alert" class="rounded-xl border border-[#e6b9b4] bg-[#fdf2f1] px-4 py-3 text-sm font-medium text-[#8b2c24]">
                    <?= e($flashError) ?>
                </div>
            </div>
        <?php endif; ?>

        <?= $content ?>
    </main>

    <footer class="border-t border-[#ddd7cb] bg-white/60">
        <div class="mx-auto flex max-w-6xl flex-col sm:flex-row items-center justify-between gap-2 px-4 sm:px-6 py-5 text-xs text-[#5d6560]">
            <span>&copy; <?= date('Y') ?> TrailCart. Engineered for the open trail.</span>
            <span>Travel Gear E-Commerce Platform</span>
        </div>
    </footer>

    <script src="/assets/js/auth.js" defer></script>
    <script src="/assets/js/products.js" defer></script>
    <script src="/assets/js/cart.js" defer></script>
    <script src="/assets/js/checkout.js" defer></script>
</body>
</html>
