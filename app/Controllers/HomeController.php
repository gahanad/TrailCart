<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;

class HomeController extends Controller
{
    public function index(): void
    {
        $user = auth_user();
        $greeting = $user !== null
            ? 'Signed in as ' . e($user['name']) . ' (' . e($user['role']) . ').'
            : 'Built for trails, camps, and long horizons.';

        $actions = $user !== null
            ? (
                is_admin()
                    ? '<a href="/admin" class="inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Open Admin Dashboard</a>'
                    : '<span class="inline-flex items-center rounded-lg bg-[#e8e3d9] px-4 py-2 text-sm font-medium text-[#1f3a2e]">Customer Account Active</span>'
            )
            : '<a href="/register" class="inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Create Account</a>'
              . '<a href="/login" class="inline-flex items-center justify-center rounded-lg border border-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-[#1f3a2e] hover:bg-[#e8e3d9] transition">Sign In</a>';

        $content = '<section class="mx-auto max-w-3xl px-6 py-20 text-center">'
            . '<p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">TrailCart Travel Gear</p>'
            . '<h1 class="mt-4 text-4xl sm:text-5xl font-semibold tracking-tight text-[#1f3a2e]">Welcome to TrailCart</h1>'
            . '<p class="mt-4 text-base sm:text-lg text-[#4a524d]">' . $greeting . '</p>'
            . '<div class="mt-8 flex flex-wrap items-center justify-center gap-3">' . $actions . '</div>'
            . '</section>';

        $this->view('home', [
            'title' => 'TrailCart',
            'contentHtml' => $content,
        ]);
    }
}
