<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

$loginError = isset($error) && is_string($error) ? $error : null;
$oldEmail = isset($old['email']) && is_string($old['email']) ? $old['email'] : '';
?>
<section class="mx-auto max-w-5xl px-4 sm:px-6 py-10 sm:py-16">
    <div class="grid overflow-hidden rounded-2xl border border-[#ddd7cb] bg-white shadow-sm lg:grid-cols-12">
        <aside class="relative hidden lg:flex lg:col-span-5 flex-col justify-between bg-[#1f3a2e] p-10 text-[#f5f3ee]">
            <svg class="pointer-events-none absolute inset-0 h-full w-full opacity-10" viewBox="0 0 400 500" fill="none" aria-hidden="true">
                <path d="M-40 120 C80 40, 220 200, 440 90" stroke="currentColor" stroke-width="1.5"/>
                <path d="M-40 200 C100 120, 240 280, 440 170" stroke="currentColor" stroke-width="1.5"/>
                <path d="M-40 280 C120 200, 260 360, 440 250" stroke="currentColor" stroke-width="1.5"/>
                <path d="M-40 360 C140 280, 280 440, 440 330" stroke="currentColor" stroke-width="1.5"/>
                <path d="M-40 440 C160 360, 300 520, 440 410" stroke="currentColor" stroke-width="1.5"/>
            </svg>
            <div class="relative">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#d6a26d]">Member Access</p>
                <h2 class="mt-3 font-display text-3xl font-bold leading-tight">Gear up for your next expedition.</h2>
                <p class="mt-4 text-sm leading-relaxed text-[#d3dcd6]">
                    Sign in to manage your TrailCart account with protected sessions and encrypted credentials.
                </p>
            </div>
            <div class="relative border-t border-white/15 pt-5 text-xs text-[#b8c6bd]">
                Protected by CSRF tokens, bcrypt hashing, and rate-limited authentication.
            </div>
        </aside>

        <div class="p-6 sm:p-10 lg:col-span-7">
            <div class="mx-auto max-w-md">
                <h1 class="font-display text-2xl sm:text-3xl font-bold tracking-tight text-[#1f3a2e]">Sign In</h1>
                <p class="mt-2 text-sm text-[#525a55]">Enter your email and password to access your account.</p>

                <?php if ($loginError !== null && $loginError !== ''): ?>
                    <div role="alert" class="mt-6 rounded-xl border border-[#e6b9b4] bg-[#fdf2f1] px-4 py-3 text-sm font-medium text-[#8b2c24]">
                        <?= e($loginError) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="/login" class="mt-6 space-y-5" novalidate>
                    <?= csrf_field() ?>

                    <div>
                        <label for="login-email" class="block text-sm font-medium text-[#1c1f1d]">Email address</label>
                        <input
                            id="login-email"
                            name="email"
                            type="email"
                            required
                            autocomplete="email"
                            value="<?= e($oldEmail) ?>"
                            placeholder="you@example.com"
                            class="mt-1.5 block w-full rounded-lg border border-[#cfc8ba] bg-white px-3.5 py-2.5 text-sm text-[#1c1f1d] placeholder:text-[#8b908c] shadow-sm transition focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                    </div>

                    <div>
                        <label for="login-password" class="block text-sm font-medium text-[#1c1f1d]">Password</label>
                        <div class="relative mt-1.5">
                            <input
                                id="login-password"
                                name="password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter your password"
                                class="block w-full rounded-lg border border-[#cfc8ba] bg-white px-3.5 py-2.5 pr-11 text-sm text-[#1c1f1d] placeholder:text-[#8b908c] shadow-sm transition focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                            >
                            <button
                                type="button"
                                data-toggle-password="login-password"
                                aria-label="Show password"
                                aria-pressed="false"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-[#525a55] hover:text-[#1f3a2e] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241] rounded-r-lg"
                            >
                                <svg class="h-5 w-5" data-icon-show viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                                <svg class="hidden h-5 w-5" data-icon-hide viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-6.5 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94"/>
                                    <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19"/>
                                    <path d="m1 1 22 22"/>
                                    <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button
                        type="submit"
                        class="w-full rounded-lg bg-[#1f3a2e] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2e5241] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241] focus-visible:ring-offset-2"
                    >
                        Sign In
                    </button>
                </form>

                <p class="mt-6 text-center text-sm text-[#525a55]">
                    New to TrailCart?
                    <a href="/register" class="font-semibold text-[#1f3a2e] underline decoration-[#c47d3b] decoration-2 underline-offset-4 hover:text-[#2e5241]">Create an account</a>
                </p>
            </div>
        </div>
    </div>
</section>
