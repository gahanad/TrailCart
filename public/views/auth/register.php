<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

/** @var array<string, string> $errors */
$errors = isset($errors) && is_array($errors) ? $errors : [];
$oldName = isset($old['name']) && is_string($old['name']) ? $old['name'] : '';
$oldEmail = isset($old['email']) && is_string($old['email']) ? $old['email'] : '';
?>
<section class="mx-auto max-w-5xl px-4 sm:px-6 py-10 sm:py-16">
    <div class="grid overflow-hidden rounded-2xl border border-[#ddd7cb] bg-white shadow-sm lg:grid-cols-12">
        <aside class="relative hidden lg:flex lg:col-span-5 flex-col justify-between bg-[#1c1f1d] p-10 text-[#f5f3ee]">
            <svg class="pointer-events-none absolute inset-0 h-full w-full opacity-10" viewBox="0 0 400 560" fill="none" aria-hidden="true">
                <circle cx="200" cy="240" r="90" stroke="currentColor" stroke-width="1.5"/>
                <circle cx="200" cy="240" r="145" stroke="currentColor" stroke-width="1.5"/>
                <circle cx="200" cy="240" r="200" stroke="currentColor" stroke-width="1.5"/>
                <circle cx="200" cy="240" r="255" stroke="currentColor" stroke-width="1.5"/>
            </svg>
            <div class="relative">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#d6a26d]">Join TrailCart</p>
                <h2 class="mt-3 font-display text-3xl font-bold leading-tight">Built for trails, camps, and long horizons.</h2>
                <p class="mt-4 text-sm leading-relaxed text-[#cfd4d1]">
                    Create your customer account in under a minute to prepare for faster checkouts and order tracking.
                </p>
            </div>
            <ul class="relative space-y-2.5 border-t border-white/15 pt-5 text-xs text-[#cfd4d1]">
                <li class="flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-[#c47d3b]"></span>Passwords hashed with modern PHP defaults</li>
                <li class="flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-[#c47d3b]"></span>Strict HttpOnly &amp; SameSite=Lax sessions</li>
                <li class="flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-[#c47d3b]"></span>CSRF protection on every form submission</li>
            </ul>
        </aside>

        <div class="p-6 sm:p-10 lg:col-span-7">
            <div class="mx-auto max-w-md">
                <h1 class="font-display text-2xl sm:text-3xl font-bold tracking-tight text-[#1f3a2e]">Create Account</h1>
                <p class="mt-2 text-sm text-[#525a55]">Register a TrailCart customer account.</p>

                <?php if (isset($errors['general'])): ?>
                    <div role="alert" class="mt-6 rounded-xl border border-[#e6b9b4] bg-[#fdf2f1] px-4 py-3 text-sm font-medium text-[#8b2c24]">
                        <?= e($errors['general']) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="/register" class="mt-6 space-y-4" novalidate>
                    <?= csrf_field() ?>

                    <div>
                        <label for="register-name" class="block text-sm font-medium text-[#1c1f1d]">Full name</label>
                        <input
                            id="register-name"
                            name="name"
                            type="text"
                            required
                            minlength="2"
                            maxlength="100"
                            autocomplete="name"
                            value="<?= e($oldName) ?>"
                            placeholder="Aarav Mehta"
                            aria-invalid="<?= isset($errors['name']) ? 'true' : 'false' ?>"
                            <?= isset($errors['name']) ? 'aria-describedby="register-name-error"' : '' ?>
                            class="mt-1.5 block w-full rounded-lg border <?= isset($errors['name']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> bg-white px-3.5 py-2.5 text-sm text-[#1c1f1d] placeholder:text-[#8b908c] shadow-sm transition focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                        <?php if (isset($errors['name'])): ?>
                            <p id="register-name-error" class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['name']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="register-email" class="block text-sm font-medium text-[#1c1f1d]">Email address</label>
                        <input
                            id="register-email"
                            name="email"
                            type="email"
                            required
                            maxlength="255"
                            autocomplete="email"
                            value="<?= e($oldEmail) ?>"
                            placeholder="you@example.com"
                            aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>"
                            <?= isset($errors['email']) ? 'aria-describedby="register-email-error"' : '' ?>
                            class="mt-1.5 block w-full rounded-lg border <?= isset($errors['email']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> bg-white px-3.5 py-2.5 text-sm text-[#1c1f1d] placeholder:text-[#8b908c] shadow-sm transition focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                        >
                        <?php if (isset($errors['email'])): ?>
                            <p id="register-email-error" class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['email']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="register-password" class="block text-sm font-medium text-[#1c1f1d]">Password</label>
                        <div class="relative mt-1.5">
                            <input
                                id="register-password"
                                name="password"
                                type="password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="At least 8 characters"
                                aria-invalid="<?= isset($errors['password']) ? 'true' : 'false' ?>"
                                <?= isset($errors['password']) ? 'aria-describedby="register-password-error"' : 'aria-describedby="register-password-hint"' ?>
                                class="block w-full rounded-lg border <?= isset($errors['password']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> bg-white px-3.5 py-2.5 pr-11 text-sm text-[#1c1f1d] placeholder:text-[#8b908c] shadow-sm transition focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                            >
                            <button
                                type="button"
                                data-toggle-password="register-password"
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
                        <?php if (isset($errors['password'])): ?>
                            <p id="register-password-error" class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['password']) ?></p>
                        <?php else: ?>
                            <p id="register-password-hint" class="mt-1.5 text-xs text-[#6a726d]">Use at least 8 characters.</p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="register-password-confirm" class="block text-sm font-medium text-[#1c1f1d]">Confirm password</label>
                        <div class="relative mt-1.5">
                            <input
                                id="register-password-confirm"
                                name="password_confirmation"
                                type="password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Re-enter your password"
                                aria-invalid="<?= isset($errors['password_confirmation']) ? 'true' : 'false' ?>"
                                <?= isset($errors['password_confirmation']) ? 'aria-describedby="register-confirm-error"' : '' ?>
                                class="block w-full rounded-lg border <?= isset($errors['password_confirmation']) ? 'border-[#b83c32]' : 'border-[#cfc8ba]' ?> bg-white px-3.5 py-2.5 pr-11 text-sm text-[#1c1f1d] placeholder:text-[#8b908c] shadow-sm transition focus:border-[#2e5241] focus:outline-none focus:ring-2 focus:ring-[#2e5241]/25"
                            >
                            <button
                                type="button"
                                data-toggle-password="register-password-confirm"
                                aria-label="Show confirm password"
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
                        <?php if (isset($errors['password_confirmation'])): ?>
                            <p id="register-confirm-error" class="mt-1.5 text-xs font-medium text-[#8b2c24]"><?= e($errors['password_confirmation']) ?></p>
                        <?php endif; ?>
                    </div>

                    <button
                        type="submit"
                        class="mt-2 w-full rounded-lg bg-[#1f3a2e] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2e5241] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2e5241] focus-visible:ring-offset-2"
                    >
                        Create Account
                    </button>
                </form>

                <p class="mt-6 text-center text-sm text-[#525a55]">
                    Already have an account?
                    <a href="/login" class="font-semibold text-[#1f3a2e] underline decoration-[#c47d3b] decoration-2 underline-offset-4 hover:text-[#2e5241]">Sign in</a>
                </p>
            </div>
        </div>
    </div>
</section>
